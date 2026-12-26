<?php

namespace App\Services\Learning;

use App\Enums\ContentType;
use App\Models\AppSetting;
use App\Models\Mistake;
use App\Models\Passage;
use App\Models\Pattern;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\Student;
use App\Models\Unit;
use App\Services\Content\Publishing;
use App\Services\Content\QuestionSupply;
use App\Services\Content\Templates;
use App\Services\Contributions\Contributing;
use App\Services\Exams\Marking;
use App\Support\Levels;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * The practice ladder (Sprint 5).
 *
 * - Live questions only (see Publishing: expert-approved, or passed the automatic checks), L1–L5, every question type (pattern) of the chapter
 *   in turn, and every answer format (one answer, more than one, numerical).
 * - Toughness rises when answers are right: a right answer, given without a hint and not a guess,
 *   moves up a level. A right guess or a right answer after a hint stays at the level. Two wrong
 *   answers in a row move one level down, so the student builds back up.
 * - Two-step hints, a worked solution, and "why not B?" for every wrong option.
 * - "How sure are you?" (Sure / Think so / Guessing) is optional. Sure-but-wrong answers are
 *   misconceptions and come first in the mistake notebook.
 * - Due mistakes from the chapter are mixed in; a mistake round works through all due mistakes.
 * - No score, no rank: the summary says how far the student climbed and what is left to fix.
 */
class Practice
{
    public const DEFAULTS = [
        'session_size' => 15,       // questions in a practice sitting
        'revise_size' => 10,        // questions in a revision sitting
        'mistakes_size' => 10,      // questions in a mistake round
        'max_level' => Levels::MAX, // Sprint 19F: seven levels
        'down_after_wrong' => 2,    // wrong answers in a row before the level steps down
        'mistakes_mixed_in' => 3,   // due mistakes of the chapter mixed into a practice sitting
        'repeat_after_days' => 21,  // a question answered right does not come back sooner (while others remain)
        'repeat_family_days' => 60, // Sprint 16B: no other question of the same family (template or same question with new numbers) sooner
    ];

    public const CONFIDENCE = ['sure', 'think', 'guess'];

    /** Questions in an offline pack. */
    public const PACK_MAX = 80;

    /** Sprint 23A: answer formats that fit a WhatsApp reply. */
    public const WHATSAPP_TYPES = ['single', 'numerical', 'integer'];

    public function __construct(private Mistakes $mistakes) {}

    public function rules(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) AppSetting::get('practice.rules', []), self::DEFAULTS));
    }

    /**
     * The level rule, shared with the app for offline practice (apps/student/src/lib/ladder.ts).
     */
    public static function nextLevel(int $level, bool $correct, ?string $confidence, int $hints, int $wrongInARow, int $max, int $downAfter): int
    {
        if ($correct) {
            return ($confidence !== 'guess' && $hints === 0) ? min($max, $level + 1) : $level;
        }

        return $wrongInARow >= $downAfter ? max(1, $level - 1) : $level;
    }

    /** Starts (or resumes) a sitting. */
    public function start(Student $student, string $kind, ?Unit $unit, ?PlanTask $task): PracticeSession
    {
        $rules = $this->rules();
        if ($task) {
            abort_unless($task->student_id === $student->id && in_array($task->kind, ['practice', 'revise', 'recap'], true), 404);
            $unit ??= Unit::find($task->unit_id);
            $kind = $task->kind === 'recap' ? 'revise' : $task->kind; // final-week recap is a revision sitting
        }
        if (! in_array($kind, ['mistakes', 'recap_week'], true) && ! $unit) {
            throw ValidationException::withMessages(['unit_id' => 'Choose a chapter to practise.']);
        }

        $active = PracticeSession::query()->where('student_id', $student->id)->where('status', 'active')->where('kind', $kind)
            ->when(! in_array($kind, ['mistakes', 'recap_week'], true), fn ($q) => $q->where('unit_id', $unit->id))->latest('id')->first();
        if ($active) {
            return $active;
        }

        if ($kind === 'mistakes') {
            $queue = $this->mistakes->dueIds($student, (int) $rules['mistakes_size']);
            if (! $queue) {
                throw new HttpResponseException(response()->json(['message' => 'Nothing to fix today. Your notebook is all caught up.', 'code' => 'nothing_due'], 409));
            }

            return PracticeSession::create(['student_id' => $student->id, 'status' => 'active', 'kind' => 'mistakes', 'size' => count($queue), 'queue' => $queue, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        }

        if ($kind === 'ncert') {
            // Sprint 19D: NCERT lines asked before.
            $queue = app(Ncert::class)->queue($student, $unit);
            if (! $queue) {
                throw new HttpResponseException(response()->json(['message' => 'NCERT line practice for this chapter opens once its NCERT lines are tagged. Practise the chapter for now.', 'code' => 'ncert_not_ready'], 409));
            }

            return PracticeSession::create(['student_id' => $student->id, 'unit_id' => $unit->id, 'status' => 'active', 'kind' => 'ncert', 'size' => count($queue), 'queue' => $queue, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        }

        if ($kind === 'recap_week') {
            $queue = $this->recapQueue($student);
            if (! $queue) {
                throw new HttpResponseException(response()->json(['message' => 'No slips this week. Brilliant! Try a refresh session on an older chapter instead.', 'code' => 'nothing_to_recap'], 409));
            }

            return PracticeSession::create(['student_id' => $student->id, 'status' => 'active', 'kind' => 'recap_week', 'size' => count($queue), 'queue' => $queue, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        }

        if ($this->pool($unit->id)->isEmpty()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Practice for this chapter is being prepared by our teachers. Try another chapter for now.',
                'code' => 'practice_not_ready',
            ], 409));
        }
        $previous = PracticeSession::query()->where('student_id', $student->id)->where('unit_id', $unit->id)->where('status', 'completed')->latest('updated_at')->latest('id')->first();
        $level = (int) ($previous?->level ?? $task?->level ?? 1);
        if ($kind === 'revise') {
            $level = max(1, $level - 1); // revision warms up a step below where the student finished
        }
        $level = max(1, min((int) $rules['max_level'], $level));

        return PracticeSession::create([
            'student_id' => $student->id, 'status' => 'active', 'unit_id' => $unit->id, 'plan_task_id' => $task?->id, 'kind' => $kind,
            'size' => (int) ($kind === 'revise' ? $rules['revise_size'] : $rules['session_size']),
            'level_start' => $level, 'level' => $level, 'level_best' => $level,
        ]);
    }

    /** Live questions of a chapter. */
    private function pool(int $unitId): Collection
    {
        return Question::query()->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where('topics.unit_id', $unitId)->tap(fn ($q) => Publishing::questions($q))
            ->get(['questions.id', 'questions.level', 'questions.pattern_id', 'questions.answer_type', 'questions.family_key']);
    }

    /** The question on screen with the sitting's progress, or null when the sitting is over. */
    public function step(PracticeSession $s): ?array
    {
        if ($s->status === 'completed') {
            return null;
        }
        $attempts = $s->attempts()->orderBy('id')->get();
        if ($attempts->count() >= $s->size) {
            return null;
        }
        $question = $s->current_question_id && ! $attempts->contains('question_id', $s->current_question_id)
            ? Question::find($s->current_question_id)
            : $this->pick($s, $attempts);
        if (! $question) {
            return null;
        }
        if ($question->id !== $s->current_question_id) {
            $s->update(['current_question_id' => $question->id]);
        }
        $returning = Mistake::query()->where('student_id', $s->student_id)->where('question_id', $question->id)->where('status', 'open')->exists();

        return [
            'question' => self::questionPayload($question) + ['from_notebook' => $returning,
                // Sprint 17C: "a step back" or "the same idea again".
                'step' => in_array($question->id, $s->steps['easier'] ?? [], true) ? 'easier' : (($s->steps['back'] ?? null) === $question->id ? 'back' : (($s->steps['stretch'] ?? null) === $question->id ? 'stretch' : null))],
            // Sprint 18B (walkthrough): stepping stones are a side step, so the count does not grow under the student.
            'progress' => ['asked' => max(0, $attempts->count() - (int) ($s->summary['stepping_done'] ?? 0)), 'total' => $s->size - (int) ($s->summary['stepping_added'] ?? 0),
                'level' => $s->level, 'max_level' => (int) $this->rules()['max_level']],
        ];
    }

    /** What the app shows before an answer: never the answer, hints, solution or rationale. */
    public static function questionPayload(Question $q): array
    {
        return [
            'id' => $q->id,
            'stem' => $q->stem,
            'answer_type' => $q->answer_type,
            'options' => collect($q->options ?? [])->map(fn ($o) => ['label' => $o['label'], 'text' => $o['text']])->values()->all(),
            // Sprint 21A: matching lists and the passage (question stem) a question belongs to.
            'lists' => $q->lists ?: null,
            'passage' => $q->passage_id ? Passage::query()->whereKey($q->passage_id)->value('body') : null,
            'level' => $q->level,
            'kind' => $q->pattern?->name,
            'hints' => count($q->hints ?? []),
            'estimated_seconds' => $q->estimated_seconds,
            // Sprint 24C: the Kannada version, shown with the English in practice (English is final).
            'kn' => $q->translationFor('kn'),
            'demo' => $q->source === 'demo',
            // Sprint 13: a contributor's figure (a signed link that lasts longer than an offline pack).
            'figure_url' => $q->figure_path ? URL::temporarySignedRoute('figures.show', now()->addDays(8), ['question' => $q->id]) : null,
            // Sprint 18D: a problem scene to see the situation before solving (no 3D model files, so it works offline too).
            'scene' => $q->scene ?: null,
        ];
    }

    private function pick(PracticeSession $s, Collection $attempts): ?Question
    {
        $seen = $attempts->pluck('question_id')->all();
        if (in_array($s->kind, ['mistakes', 'recap_week', 'ncert'], true)) {
            $id = collect($s->queue ?? [])->first(fn ($id) => ! in_array($id, $seen, true));

            return $id ? Question::find($id) : null;
        }
        $rules = $this->rules();

        // Sprint 17C: stepping stones planned after a wrong answer come first, then the idea again.
        $steps = $s->steps ?? [];
        foreach ([...($steps['easier'] ?? []), $steps['back'] ?? null] as $id) {
            if ($id && ! in_array($id, $seen, true) && ($q = Question::with('pattern')->find($id))) {
                return $q;
            }
        }
        if ($steps) {
            $s->update(['steps' => null]);
        }

        // Every fourth question: a mistake from this chapter that is due to come back.
        $mixedIn = $attempts->filter(fn ($a) => in_array($a->question_id, $s->queue ?? [], true))->count();
        if ($s->kind !== 'whatsapp' && ($attempts->count() + 1) % 4 === 0 && $mixedIn < $rules['mistakes_mixed_in']) {
            $due = array_values(array_diff($this->mistakes->dueIds(Student::find($s->student_id), 5, $s->unit_id), $seen));
            if ($due) {
                $s->update(['queue' => [...($s->queue ?? []), $due[0]]]);

                return Question::find($due[0]);
            }
        }

        $pool = $this->pool($s->unit_id)->reject(fn ($q) => in_array($q->id, $seen, true));
        if ($s->kind === 'whatsapp') {
            // Sprint 23A: on WhatsApp only formats that fit a reply (A/B/C/D or a number).
            $pool = $pool->whereIn('answer_type', self::WHATSAPP_TYPES)->values();
        }
        if ($pool->isEmpty()) {
            return null;
        }
        // Sprint 19F: every sixth question, a stretch one or two levels up, so the deepest levels are seen early.
        if (in_array($s->kind, ['practice', 'revise', 'whatsapp'], true) && ($attempts->count() + 1) % 6 === 0 && $s->level < (int) $rules['max_level']) {
            foreach ([2, 1] as $up) {
                $stretch = $pool->firstWhere('level', min((int) $rules['max_level'], $s->level + $up));
                if ($stretch) {
                    $s->update(['steps' => ['stretch' => $stretch->id],
                        'summary' => array_merge($s->summary ?? [], ['stepping_added' => ($s->summary['stepping_added'] ?? 0) + 1])]);

                    return Question::with('pattern')->find($stretch->id);
                }
            }
        }
        $history = PracticeAttempt::query()->where('student_id', $s->student_id)->where('unit_id', $s->unit_id)->get(['question_id', 'correct', 'created_at']);
        $recentRight = $history->where('correct', true)->where('created_at', '>=', now()->subDays((int) $rules['repeat_after_days']))->pluck('question_id')->flip();
        $fresh = $pool->reject(fn ($q) => $recentRight->has($q->id));
        $pool = $fresh->isNotEmpty() ? $fresh : $pool;
        // Sprint 16B: one question per family at a time, across every chapter: not the same question with
        // new numbers in this sitting, nor within the family window, while other questions remain.
        $families = $this->familiesMet($s->student_id, $seen, (int) $rules['repeat_family_days']);
        $unmet = $pool->reject(fn ($q) => $q->family_key && isset($families[$q->family_key]) && $families[$q->family_key] !== $q->id);
        $pool = $unmet->isNotEmpty() ? $unmet : $pool;

        $patternSeen = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $s->student_id)->where('practice_attempts.unit_id', $s->unit_id)
            ->selectRaw('questions.pattern_id as p, count(*) as n')->groupBy('questions.pattern_id')->pluck('n', 'p');
        $askedBefore = $history->pluck('question_id')->flip();
        $typesNow = Question::query()->whereIn('id', $seen)->pluck('answer_type')->countBy();
        $metNow = Question::query()->whereIn('id', $seen)->pluck('pattern_id')->filter()->flip();

        $best = $pool->sortBy(fn ($q) => [
            abs($q->level - $s->level) * 1000 + ($q->level < $s->level ? 1 : 0)    // the level wanted, else the nearest
            + ($metNow->has($q->pattern_id) ? 1500 : 0)                              // every type in a sitting before any repeats: an unmet type may be one level off, never two
            + (int) ($patternSeen[$q->pattern_id ?? 0] ?? 0) * 10                    // the question type met least
            + (int) ($typesNow[$q->answer_type] ?? 0) * 3                            // vary the answer format
            + ($askedBefore->has($q->id) ? 5 : 0),                                   // something new before a repeat
            random_int(0, 1000),
        ])->first();

        return Question::with('pattern')->find($best->id);
    }

    /**
     * Sprint 17D: the weekly recap. This week's slips (wrong answers, and right answers given after a hint
     * or as a guess) come back as the same idea in fresh numbers where possible: a variant of the same
     * template, or another unseen question of the same type and level. At most 10, hardest first, so the
     * recap ends on wins.
     */
    public function recapQueue(Student $student): array
    {
        $slips = PracticeAttempt::query()->with('question')->where('student_id', $student->id)->where('created_at', '>=', now()->subDays(7))
            ->where('skipped', false)->where(fn ($w) => $w->where('correct', false)->orWhere('hints_used', '>', 0)->orWhere('confidence', 'guess'))
            ->latest('id')->get()->unique('question_id')->take(10);
        $seen = PracticeAttempt::query()->where('student_id', $student->id)->pluck('question_id')->all();
        $queue = [];
        foreach ($slips as $a) {
            $q = $a->question;
            if (! $q) {
                continue;
            }
            $fresh = null;
            if ($q->template_id && ($t = QuestionTemplate::query()->where('status', 'approved')->find($q->template_id))) {
                $before = Question::query()->where('template_id', $t->id)->max('id') ?? 0;
                if (app(Templates::class)->generate($t, 1) > 0) {
                    $fresh = Question::query()->where('template_id', $t->id)->where('id', '>', $before)->value('id');
                }
            }
            $fresh ??= Question::query()->tap(fn ($x) => Publishing::questions($x))->whereNotIn('id', [...$seen, ...array_column($queue, 'id')])
                ->where('level', $q->level)->when($q->pattern_id, fn ($x) => $x->where('pattern_id', $q->pattern_id), fn ($x) => $x->where('topic_id', $q->topic_id))
                ->inRandomOrder()->value('id');
            $queue[] = ['id' => $fresh ?? $q->id, 'level' => $q->level];
        }

        return collect($queue)->sortByDesc('level')->pluck('id')->unique()->values()->all();
    }

    /**
     * Sprint 17C: after a wrong answer, one or two easier questions on the same idea (same question type,
     * lower levels), then the idea again in fresh numbers (a variant of the same template, or another
     * unseen question of the same type and level). The sitting grows by these questions, at most six a sitting.
     */
    private function planSteps(PracticeSession $s, Question $q): bool
    {
        if ($q->level <= 1 || ($s->summary['stepping_added'] ?? 0) >= 6) {
            return false;
        }
        $seen = $s->attempts()->pluck('question_id')->all();
        $same = fn ($query) => $q->pattern_id ? $query->where('questions.pattern_id', $q->pattern_id) : $query->where('questions.topic_id', $q->topic_id);
        $live = fn () => Question::query()->tap(fn ($x) => Publishing::questions($x))->whereNotIn('questions.id', [...$seen, $q->id])->tap($same);
        $easier = $live()->where('questions.level', '<', $q->level)->orderByDesc('questions.level')->inRandomOrder()->limit(2)->pluck('questions.id')->all();
        if (! $easier && $q->pattern_id) { // no easier question of this type yet: the same topic still rebuilds the idea
            $easier = Question::query()->tap(fn ($x) => Publishing::questions($x))->whereNotIn('questions.id', [...$seen, $q->id])
                ->where('questions.topic_id', $q->topic_id)->where('questions.level', '<', $q->level)->orderByDesc('questions.level')->inRandomOrder()->limit(2)->pluck('questions.id')->all();
        }
        if (! $easier) {
            return false;
        }
        $back = null;
        if ($q->template_id && ($t = QuestionTemplate::query()->where('status', 'approved')->find($q->template_id))) {
            $before = Question::query()->where('template_id', $t->id)->max('id') ?? 0;
            if (app(Templates::class)->generate($t, 1) > 0) {
                $back = Question::query()->where('template_id', $t->id)->where('id', '>', $before)->value('id');
            }
        }
        $back ??= $live()->where('questions.level', $q->level)->whereNotIn('questions.id', $easier)
            ->when($q->family_key, fn ($x) => $x->where(fn ($w) => $w->whereNull('questions.family_key')->orWhere('questions.family_key', '!=', $q->family_key)))
            ->inRandomOrder()->value('questions.id');
        $added = count($easier) + ($back ? 1 : 0);
        $s->update([
            'steps' => ['for' => $q->id, 'easier' => $easier, 'back' => $back],
            'size' => $s->size + $added,
            'summary' => array_merge($s->summary ?? [], ['stepping_added' => ($s->summary['stepping_added'] ?? 0) + $added]),
        ]);

        return true;
    }

    /**
     * Families the student met in the window (or in this sitting), each with the question they met.
     *
     * @param  list<int>  $sitting
     * @return array<string, int>
     */
    private function familiesMet(int $studentId, array $sitting, int $days): array
    {
        $ids = PracticeAttempt::query()->where('student_id', $studentId)->where('created_at', '>=', now()->subDays($days))
            ->pluck('question_id')->merge($sitting)->unique()->values();
        $out = [];
        foreach (Question::query()->whereIn('id', $ids)->whereNotNull('family_key')->get(['id', 'family_key']) as $q) {
            // Two different questions of one family met already: mark the family so neither comes back.
            $out[$q->family_key] = isset($out[$q->family_key]) && $out[$q->family_key] !== $q->id ? -1 : $q->id;
        }

        return $out;
    }

    /**
     * Sprint 17C: where the student stands with one question type: to_meet, met, or mastered (at least
     * three right including one at level 3 or above, and 4 of the last 5 right).
     */
    public function typeState(Student $student, int $unitId, int $patternId): string
    {
        $rows = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->where('practice_attempts.unit_id', $unitId)->where('questions.pattern_id', $patternId)
            ->where('practice_attempts.skipped', false)->orderByDesc('practice_attempts.id')->get(['practice_attempts.correct', 'questions.level']);
        if ($rows->isEmpty()) {
            return 'to_meet';
        }
        $right = $rows->where('correct', true);
        $mastered = $right->count() >= 3 && $right->contains(fn ($r) => $r->level >= 3) && $rows->take(5)->where('correct', true)->count() >= min(4, $rows->take(5)->count());

        return $mastered && $rows->count() >= 3 ? 'mastered' : 'met';
    }

    /** Asks for the next hint of the question on screen. */
    public function hint(PracticeSession $s, int $questionId): array
    {
        $this->assertCurrent($s, $questionId);
        $q = Question::findOrFail($questionId);
        $hints = array_values($q->hints ?? []);
        if (! $hints) {
            throw ValidationException::withMessages(['question_id' => 'This question has no hints.']);
        }
        $key = "practice-hints:{$s->id}:{$questionId}";
        $n = min(count($hints), (int) Cache::get($key, 0) + 1);
        Cache::put($key, $n, now()->addDay());

        return ['hint' => $hints[$n - 1], 'index' => $n, 'total' => count($hints)];
    }

    private function assertCurrent(PracticeSession $s, int $questionId): void
    {
        $step = $this->step($s);
        if (! $step || $step['question']['id'] !== $questionId) {
            throw ValidationException::withMessages(['question_id' => 'Please answer the question on screen.']);
        }
    }

    /** Checks an answer and returns the feedback, the new level and the next step. */
    public function answer(PracticeSession $s, array $data): array
    {
        if ($s->status === 'completed') {
            throw ValidationException::withMessages(['question_id' => 'This practice is already finished.']);
        }
        $this->assertCurrent($s, (int) $data['question_id']);
        $rules = $this->rules();
        $q = Question::with('topic')->findOrFail($data['question_id']);
        $skipped = (bool) ($data['skipped'] ?? false);
        $confidence = in_array($data['confidence'] ?? null, self::CONFIDENCE, true) ? $data['confidence'] : null;
        $hints = (int) Cache::pull("practice-hints:{$s->id}:{$q->id}", 0);
        $correct = ! $skipped && DiagnosticEngine::isCorrect($q, $data['answer'] ?? null);

        return DB::transaction(function () use ($s, $q, $data, $skipped, $confidence, $hints, $correct, $rules) {
            $attempt = PracticeAttempt::create([
                'practice_session_id' => $s->id, 'student_id' => $s->student_id, 'question_id' => $q->id, 'unit_id' => $q->topic?->unit_id,
                'level' => $q->level, 'answer' => $skipped ? null : ['value' => $data['answer'] ?? null], 'correct' => $correct, 'skipped' => $skipped,
                'confidence' => $confidence, 'hints_used' => $hints, 'seconds' => min(1800, (int) ($data['seconds'] ?? 0)),
            ]);
            $s->increment('seconds', $attempt->seconds);

            return $this->afterAnswer($s->fresh(), $q, $attempt, $rules);
        });
    }

    /** Level change, notebook and Gargi's words for a recorded attempt. */
    private function afterAnswer(PracticeSession $s, Question $q, PracticeAttempt $attempt, array $rules): array
    {
        $student = Student::find($s->student_id);
        $open = $this->mistakes->open($student, $q->id);
        $mistake = null;
        $notebook = null;
        if ($attempt->correct && $open) {
            $notebook = $this->mistakes->rightAgain($open);
        } elseif (! $attempt->correct && (($s->steps['stretch'] ?? null) !== $q->id)) { // Sprint 19F: a missed stretch is not a mistake
            $mistake = $this->mistakes->record($attempt);
        }

        $from = $s->level;
        $to = $from;
        $steps = $s->steps ?? [];
        $role = in_array($q->id, $steps['easier'] ?? [], true) ? 'easier' : (($steps['back'] ?? null) === $q->id ? 'back' : (($steps['stretch'] ?? null) === $q->id ? 'stretch' : null));
        if ($role === 'stretch') {
            // Sprint 19F: a stretch question never moves the level, right or wrong.
        } elseif ($role === 'easier' && $attempt->correct) {
            // A stepping stone answered right rebuilds the idea; it never moves the level up.
        } elseif (! in_array($s->kind, ['mistakes', 'recap_week', 'ncert'], true)) { // a stepping stone missed too counts towards stepping down
            $recent = $s->attempts()->orderByDesc('id')->get(['correct']);
            $wrongInARow = $recent->takeWhile(fn ($a) => ! $a->correct)->count();
            $to = self::nextLevel($from, $attempt->correct, $attempt->confidence, $attempt->hints_used, $wrongInARow, (int) $rules['max_level'], (int) $rules['down_after_wrong']);
            if ($to < $from && DB::table('wellbeing_light_days')->where('student_id', $s->student_id)->whereDate('day', Planner::today()->toDateString())->exists()) {
                $to = $from; // Sprint 12A: on a lighter day the ladder holds its level; it never drops as a penalty
            }
            $s->update(['level' => $to, 'level_best' => max($s->level_best, $to)]);
            $streak = $recent->takeWhile(fn ($a) => $a->correct)->count();
        }

        $planned = false;
        if ($role) {
            $s->update(['summary' => array_merge($s->summary ?? [], ['stepping_done' => ($s->summary['stepping_done'] ?? 0) + 1])]);
        }
        if ($role === 'back' || $role === 'stretch') {
            $s->update(['steps' => null]);
        } elseif ($role === null && ! $attempt->correct && ! $attempt->skipped && in_array($s->kind, ['practice', 'revise'], true)) {
            $planned = $this->planSteps($s, $q);
        }

        $cheer = match (true) {
            $role === 'stretch' && $attempt->correct => __('practice.stretch_right', ['level' => $q->level]),
            $role === 'stretch' => __('practice.stretch_wrong', ['level' => $q->level]),
            $role === 'back' && $attempt->correct => __('practice.step_done'),
            ! $attempt->correct && $to < $from => __('practice.wrong_down'),
            $planned => __('practice.step_back'),
            $role === 'easier' && $attempt->correct => __('practice.step_right'),
            $notebook === 'fixed' => __('practice.back_fixed'),
            $notebook === 'right' => __('practice.back_right'),
            $attempt->skipped => __('practice.skipped'),
            ! $attempt->correct && $attempt->confidence === 'sure' => __('practice.wrong_sure'),
            ! $attempt->correct && $to < $from => __('practice.wrong_down'),
            ! $attempt->correct => __('practice.wrong'),
            ($streak ?? 0) >= 3 && ($streak % 3) === 0 => __('practice.right_streak', ['count' => $streak]),
            $to > $from => __('practice.up', ['level' => $to]),
            $attempt->confidence === 'guess' => __('practice.right_guess'),
            $attempt->hints_used > 0 => __('practice.right_hint'),
            default => __('practice.top'),
        };

        $chosen = (array) ($attempt->answer['value'] ?? []);
        $next = $this->step($s->fresh());
        $summary = $next ? null : $this->complete($s->fresh())->summary;

        return [
            'result' => self::feedback($q, $chosen) + [
                'attempt_id' => $attempt->id,
                'correct' => $attempt->correct,
                'skipped' => $attempt->skipped,
                'level' => ['from' => $from, 'to' => $to],
                'cheer' => $cheer,
                'notebook' => $mistake ? ['added' => true, 'returns_on' => $mistake->due_on->toDateString(), 'ask_cause' => ! $attempt->skipped] : ($notebook ? ['status' => $notebook] : null),
            ],
            'next' => $next,
            'summary' => $summary,
        ];
    }

    /** The worked solution and "why not B?" for every wrong option. */
    public static function feedback(Question $q, array $chosen = []): array
    {
        $choice = in_array($q->answer_type, ['single', 'multiple', 'match'], true);

        return [
            'answer' => $choice ? explode(',', $q->correctKey()) : ['value' => (float) $q->numerical_answer, 'tolerance' => (float) $q->tolerance],
            'options' => $choice ? collect($q->options ?? [])->map(fn ($o) => [
                'label' => $o['label'], 'text' => $o['text'], 'correct' => (bool) $o['is_correct'],
                'chosen' => in_array($o['label'], array_map('strval', $chosen), true),
                'why_not' => $o['is_correct'] ? null : ($o['why_tempting'] ?? null),
            ])->values()->all() : [],
            'solution' => array_values($q->solution_steps ?? []),
            'concept' => $q->concept,
            'lists' => $q->lists ?: null,
            // Sprint 21A: the partial-marking coach for one-or-more answers (IIT's rule).
            'marking_coach' => $q->answer_type === 'multiple' ? Marking::coach($q, $chosen ?: null) : null,
            'ncert' => Ncert::refFor($q), // Sprint 19D: "Read in your NCERT: page, lines" (never the text)
            'credit' => Contributing::publicCredit($q->contributor_id), // Sprint 13: "Question by …" when the contributor chose it
        ];
    }

    /** Finishes a sitting: a kind summary, and the plan task ticked off. */
    public function complete(PracticeSession $s): PracticeSession
    {
        if ($s->status === 'completed') {
            return $s;
        }
        $attempts = $s->attempts()->with('question:id,pattern_id')->get();
        $message = match (true) {
            // Sprint 18E (walkthrough): a sitting with no answers claims no climb and ticks off nothing.
            $attempts->isEmpty() => __('practice.done.empty'),
            $s->kind === 'mistakes' => __('practice.done.mistakes'),
            $s->kind === 'recap_week' => __('practice.done.recap'),
            $s->level_best > $s->level_start => __('practice.done.climbed', ['from' => $s->level_start, 'to' => $s->level_best]),
            default => __('practice.done.steady', ['level' => $s->level]),
        };
        $fixed = Mistake::query()->where('student_id', $s->student_id)->where('status', 'fixed')->where('fixed_at', '>=', $s->created_at)->count();
        $s->update(['status' => 'completed', 'completed_at' => now(), 'current_question_id' => null, 'summary' => [
            'message' => $message,
            'answered' => $attempts->count(),
            'right' => $attempts->where('correct', true)->count(),
            'level_start' => $s->level_start,
            'level_best' => $attempts->isEmpty() ? $s->level_start : $s->level_best,
            'types_met' => $attempts->pluck('question.pattern_id')->filter()->unique()->count(),
            'to_fix' => $attempts->where('correct', false)->count(),
            'fixed' => $fixed,
            'cheer' => $s->unit_id ? app(QuestionSupply::class)->cheerFor(Student::find($s->student_id), $s->unit_id) : null,
        ]]);
        if ($attempts->isNotEmpty() && $s->plan_task_id && ($task = PlanTask::find($s->plan_task_id))) {
            app(Planner::class)->complete($task);
        }

        return $s;
    }

    /** Ends a sitting early (the student stops). Answered questions still count. */
    public function stop(PracticeSession $s): PracticeSession
    {
        return $s->attempts()->exists() ? $this->complete($s) : tap($s)->delete();
    }

    /**
     * The Practise tab: what is due, and every chapter that has practice, with the level the
     * student has reached and how many of the examiner's question types they have met.
     */
    public function overview(Student $student, Planner $planner): array
    {
        $chapters = $planner->queue($student);
        $unitIds = $chapters->pluck('unit_id')->all();
        $available = Question::query()->join('topics', 'topics.id', '=', 'questions.topic_id')->whereIn('topics.unit_id', $unitIds)
            ->tap(fn ($q) => Publishing::questions($q))->selectRaw('topics.unit_id as u, count(*) as n')->groupBy('topics.unit_id')->pluck('n', 'u');
        $types = Pattern::query()->join('topics', 'topics.id', '=', 'patterns.topic_id')->whereIn('topics.unit_id', $unitIds)->where('patterns.is_active', true)
            ->selectRaw('topics.unit_id as u, count(*) as n')->groupBy('topics.unit_id')->pluck('n', 'u');
        $met = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->whereNotNull('questions.pattern_id')
            ->selectRaw('practice_attempts.unit_id as u, count(distinct questions.pattern_id) as n')->groupBy('practice_attempts.unit_id')->pluck('n', 'u');
        $levels = PracticeSession::query()->where('student_id', $student->id)->whereNotNull('unit_id')->orderBy('id')->get(['unit_id', 'level'])->pluck('level', 'unit_id');
        $mastery = app(Mastery::class)->states($student, $unitIds, $chapters->pluck('state', 'unit_id')->all());

        return [
            'mistakes' => $this->mistakes->counts($student),
            'chapters' => $chapters->filter(fn ($c) => ($available[$c['unit_id']] ?? 0) > 0)->map(fn ($c) => [
                'unit_id' => $c['unit_id'], 'subject' => $c['subject'], 'title' => $c['title'], 'state' => $c['state'],
                'level' => $levels[$c['unit_id']] ?? null, 'types_met' => (int) ($met[$c['unit_id']] ?? 0), 'types_total' => (int) ($types[$c['unit_id']] ?? 0),
                'questions' => (int) $available[$c['unit_id']], 'mastery' => $mastery[$c['unit_id']]['state'] ?? 'not_started',
            ])->values()->all(),
            'max_level' => (int) $this->rules()['max_level'],
        ];
    }

    /**
     * The examiner card of a chapter: what gets asked, the traps and the time savers (all expert
     * approved), and every question type the examiner uses, with how often it appeared in past
     * papers and whether the student has met it in practice yet.
     */
    public function examiner(Student $student, Unit $unit): array
    {
        $card = Flashcards::items([$unit->id], ContentType::ExaminerCard)->first();
        $traps = Flashcards::items([$unit->id], ContentType::Traps);
        $met = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->where('practice_attempts.unit_id', $unit->id)
            ->distinct()->pluck('questions.pattern_id')->filter()->flip();
        $types = Pattern::query()->join('topics', 'topics.id', '=', 'patterns.topic_id')->where('topics.unit_id', $unit->id)->where('patterns.is_active', true)
            ->orderByDesc('patterns.past_frequency')->orderBy('patterns.id')
            ->get(['patterns.id', 'patterns.name', 'patterns.description', 'patterns.seen_in_past_papers', 'patterns.past_frequency']);

        return [
            'chapter' => $unit->title,
            'ready' => $card !== null || $traps->isNotEmpty() || $types->isNotEmpty(),
            'what_gets_asked' => $card?->body['what_gets_asked'] ?? [],
            'common_traps' => $card?->body['common_traps'] ?? [],
            'time_savers' => $card?->body['time_savers'] ?? [],
            'traps' => $traps->flatMap(fn ($i) => $i->body['items'] ?? [])->values()->all(),
            'types' => $types->map(fn ($p) => [
                'name' => $p->name, 'description' => $p->description, 'in_past_papers' => (bool) $p->seen_in_past_papers,
                'times_asked' => (int) $p->past_frequency, 'met' => $met->has($p->id),
                'state' => $this->typeState($student, $unit->id, $p->id), // Sprint 17C: the question-type map
            ])->all(),
            'demo' => (bool) (($card?->body['sample'] ?? false) || $traps->contains(fn ($i) => $i->body['sample'] ?? false)),
        ];
    }

    /**
     * An offline practice pack for a chapter (Sprint 5D, decision 13 Dec 2026): live
     * questions with their answers, hints, solutions and "why not" notes, so practice works
     * without a signal. The app keeps it encrypted and checks answers on the phone; the answers
     * come back through sync(), where the server checks them again.
     */
    public function pack(Student $student, Unit $unit): array
    {
        $rules = $this->rules();
        $questions = $this->packQuestions($unit);
        $previous = PracticeSession::query()->where('student_id', $student->id)->where('unit_id', $unit->id)->where('status', 'completed')->latest('id')->first();

        return [
            'unit_id' => $unit->id,
            'chapter' => $unit->title,
            'version' => self::packVersion($questions),
            'level' => max(1, min((int) $rules['max_level'], (int) ($previous?->level ?? 1))),
            'rules' => array_intersect_key($rules, array_flip(['session_size', 'revise_size', 'max_level', 'down_after_wrong'])),
            'questions' => $questions->map(fn (Question $q) => self::packQuestion($q))->values()->all(),
        ];
    }

    /** The chapter's live questions for an offline pack, easiest first. */
    private function packQuestions(Unit $unit): Collection
    {
        return Question::query()->with('pattern:id,name')->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where('topics.unit_id', $unit->id)->tap(fn ($q) => Publishing::questions($q))
            ->orderBy('questions.level')->orderBy('questions.id')->limit(self::PACK_MAX)->get(['questions.*']);
    }

    private static function packVersion(Collection $questions): string
    {
        return substr(sha1($questions->map(fn ($q) => $q->id.':'.$q->updated_at?->timestamp)->implode(',')), 0, 12);
    }

    private static function packQuestion(Question $q): array
    {
        return self::feedback($q) + self::questionPayload($q) + [
            'pattern_id' => $q->pattern_id,
            'hint_texts' => array_values($q->hints ?? []),
            'from_notebook' => false,
        ];
    }

    /**
     * Sync for a pack already on the phone (Sprint 13D): what changed since it was saved, so a
     * fixed question is fixed offline too, without downloading the whole pack again.
     * - replace: questions in the pack that changed (a fixed answer key, a new hint);
     * - remove: questions no longer live (hidden after reports, removed, sent back);
     * - add: new live questions, up to the pack's size.
     *
     * @param  list<int>  $have  question ids in the phone's pack
     */
    public function packChanges(Unit $unit, array $have, Carbon $since): array
    {
        $live = $this->packQuestions($unit);
        $liveIds = $live->pluck('id')->flip();
        $have = array_values(array_unique(array_map('intval', $have)));
        $remove = array_values(array_filter($have, fn ($id) => ! $liveIds->has($id)));
        $replace = $live->filter(fn (Question $q) => in_array($q->id, $have, true) && $q->updated_at?->gt($since));
        $room = max(0, self::PACK_MAX - (count($have) - count($remove)));
        $add = $live->reject(fn (Question $q) => in_array($q->id, $have, true))->take($room);

        return [
            'version' => self::packVersion($live),
            'replace' => $replace->map(fn (Question $q) => self::packQuestion($q))->values()->all(),
            'remove' => $remove,
            'add' => $add->map(fn (Question $q) => self::packQuestion($q))->values()->all(),
        ];
    }

    /**
     * Answers given offline. Each sitting becomes a finished practice sitting; every answer is
     * checked again here (the phone's check is never trusted), goes through the same level rule
     * and mistake notebook, and is saved once even if the phone sends it twice.
     *
     * @param  array<int, array{unit_id:int, plan_task_id?:int|null, finished?:bool, answers: array<int, array>}>  $sittings
     */
    public function sync(Student $student, array $sittings): array
    {
        $rules = $this->rules();
        $saved = 0;
        $repeats = 0;
        foreach ($sittings as $sitting) {
            $unit = Unit::find($sitting['unit_id']);
            $allowed = $unit ? $this->pool($unit->id)->pluck('id')->flip() : collect();
            $fresh = collect($sitting['answers'])->filter(fn ($a) => $allowed->has((int) $a['question_id']))
                ->reject(fn ($a) => PracticeAttempt::query()->where('student_id', $student->id)->where('client_id', $a['client_id'])->exists())
                ->unique('client_id')->values();
            $repeats += count($sitting['answers']) - $fresh->count();
            if (! $unit || $fresh->isEmpty()) {
                continue;
            }
            $task = isset($sitting['plan_task_id']) ? PlanTask::query()->where('student_id', $student->id)->find($sitting['plan_task_id']) : null;
            $previous = PracticeSession::query()->where('student_id', $student->id)->where('unit_id', $unit->id)->where('status', 'completed')->latest('id')->first();
            $level = max(1, min((int) $rules['max_level'], (int) ($previous?->level ?? $task?->level ?? 1)));

            DB::transaction(function () use ($student, $unit, $task, $fresh, $level, $rules, $sitting, &$saved) {
                $s = PracticeSession::create([
                    'student_id' => $student->id, 'unit_id' => $unit->id, 'plan_task_id' => $task?->id, 'kind' => 'offline',
                    'size' => $fresh->count(), 'level_start' => $level, 'level' => $level, 'level_best' => $level,
                ]);
                $wrongInARow = 0;
                foreach ($fresh as $a) {
                    $q = Question::with('topic')->find($a['question_id']);
                    $skipped = (bool) ($a['skipped'] ?? false);
                    $confidence = in_array($a['confidence'] ?? null, self::CONFIDENCE, true) ? $a['confidence'] : null;
                    $attempt = PracticeAttempt::create([
                        'practice_session_id' => $s->id, 'student_id' => $student->id, 'question_id' => $q->id, 'unit_id' => $unit->id,
                        'level' => $q->level, 'answer' => $skipped ? null : ['value' => $a['answer'] ?? null], 'skipped' => $skipped,
                        'correct' => ! $skipped && DiagnosticEngine::isCorrect($q, $a['answer'] ?? null), 'confidence' => $confidence,
                        'hints_used' => min(5, (int) ($a['hints_used'] ?? 0)), 'seconds' => min(1800, (int) ($a['seconds'] ?? 0)),
                        'cause' => in_array($a['cause'] ?? null, Mistakes::CAUSES, true) ? $a['cause'] : null, 'client_id' => $a['client_id'],
                    ]);
                    $open = $this->mistakes->open($student, $q->id);
                    if ($attempt->correct && $open) {
                        $this->mistakes->rightAgain($open);
                    } elseif (! $attempt->correct) {
                        $mistake = $this->mistakes->record($attempt);
                        if ($attempt->cause) {
                            $mistake->update(['cause' => $attempt->cause]);
                        }
                    }
                    $wrongInARow = $attempt->correct ? 0 : $wrongInARow + 1;
                    $level = self::nextLevel($level, $attempt->correct, $confidence, $attempt->hints_used, $wrongInARow, (int) $rules['max_level'], (int) $rules['down_after_wrong']);
                    $s->update(['level' => $level, 'level_best' => max($s->level_best, $level), 'seconds' => $s->seconds + $attempt->seconds]);
                    $saved++;
                }
                $s = $this->complete($s->fresh());
                if (! ($sitting['finished'] ?? true) && $task) {
                    PlanTask::query()->whereKey($task->id)->update(['status' => 'planned', 'done_at' => null]); // stopped early offline: the task stays in the plan
                }
            });
        }

        return ['saved' => $saved, 'repeats' => $repeats];
    }
}
