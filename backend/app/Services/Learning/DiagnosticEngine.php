<?php

namespace App\Services\Learning;

use App\Models\Diagnostic;
use App\Models\DiagnosticAnswer;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Services\Content\Publishing;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The starting check (about 25–30 minutes per track, can be paused).
 *
 * - Only live questions (see Publishing), levels L1–L4, never repeated.
 * - Each subject starts at L1. A correct answer moves up a level, a wrong one (or "I haven't
 *   learnt this yet") moves down: the same rule as practice, so toughness rises with success.
 * - Questions rotate across chapters so the whole syllabus is sampled.
 * - No score, rank or percentile is produced. The result is a starting map per chapter:
 *   strong, building, new, or not checked yet; and a first-week focus.
 */
class DiagnosticEngine
{
    public const TRACK_EXAM = ['neet' => 'neet-ug', 'jee' => 'jee-main'];

    public const PER_SUBJECT = 8;

    public const MAX_LEVEL = 4;

    public function start(Student $student, string $track): Diagnostic
    {
        $profile = $student->profile;
        if (! $profile || ! in_array($track, $profile->tracks(), true)) {
            throw ValidationException::withMessages(['track' => 'Choose this exam in your profile first.']);
        }
        if ($existing = $student->diagnostics()->where('track', $track)->latest('id')->first()) {
            return $existing; // resume where they paused, or show the finished map (no retakes in Sprint 3)
        }
        $plan = $this->plan($track);
        if (! $plan) {
            throw new HttpResponseException(response()->json([
                'message' => 'The starting check is being prepared by our teachers. You can begin learning now and take it later.',
                'code' => 'diagnostic_not_ready',
            ], 409));
        }

        return Diagnostic::create(['student_id' => $student->id, 'track' => $track, 'exam_id' => Exam::query()->where('code', self::TRACK_EXAM[$track])->value('id'), 'plan' => $plan]);
    }

    /** Approved L1–L4 questions of a subject, with their unit. */
    private function pool(int $subjectId): Collection
    {
        return Question::query()
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->join('units', 'units.id', '=', 'topics.unit_id')
            ->where('units.subject_id', $subjectId)
            ->tap(fn ($q) => Publishing::questions($q))
            ->whereBetween('questions.level', [1, self::MAX_LEVEL])
            ->get(['questions.id', 'questions.level', 'topics.unit_id as unit_id']);
    }

    /** Whether a starting check can be taken for this track (it has approved questions). */
    public function ready(string $track): bool
    {
        return isset(self::TRACK_EXAM[$track]) && $this->plan($track) !== [];
    }

    /** Subjects of the track's exam with how many questions each check will ask. */
    private function plan(string $track): array
    {
        $exam = Exam::query()->where('code', self::TRACK_EXAM[$track])->first();
        $subjects = $exam ? Subject::query()->where('exam_id', $exam->id)->orderBy('position')->get() : collect();

        return $subjects->map(fn (Subject $s) => ['subject_id' => $s->id, 'name' => $s->name, 'total' => min(self::PER_SUBJECT, $this->pool($s->id)->count())])
            ->filter(fn ($p) => $p['total'] > 0)->values()->all();
    }

    /** The next question, or null when the check is complete. */
    public function next(Diagnostic $d): ?array
    {
        if ($d->status === 'completed') {
            return null;
        }
        $answers = $d->answers()->orderBy('id')->get();
        foreach ($d->plan as $i => $part) {
            $mine = $answers->where('subject_id', $part['subject_id'])->values();
            if ($mine->count() >= $part['total']) {
                continue;
            }
            $last = $mine->last();
            $level = $last ? max(1, min(self::MAX_LEVEL, $last->level + ($last->correct ? 1 : -1))) : 1;
            $question = $d->current_question_id && ! $answers->contains('question_id', $d->current_question_id)
                ? Question::find($d->current_question_id)
                : $this->pick($part['subject_id'], $level, $answers->pluck('question_id')->all(), $mine->countBy('unit_id')->all());
            if ($question && $question->id !== $d->current_question_id) {
                $d->update(['current_question_id' => $question->id]);
            }
            if (! $question) {
                // Pool exhausted for this subject: close it early.
                $plan = $d->plan;
                $plan[$i]['total'] = $mine->count();
                $d->update(['plan' => $plan]);

                return $this->next($d->fresh());
            }

            return [
                'question' => [
                    'id' => $question->id, 'stem' => $question->stem, 'answer_type' => $question->answer_type,
                    'options' => collect($question->options ?? [])->map(fn ($o) => ['label' => $o['label'], 'text' => $o['text']])->values()->all(),
                ],
                'subject' => $part['name'],
                'progress' => [
                    'subject_index' => $i + 1, 'subjects' => count($d->plan), 'asked_in_subject' => $mine->count(), 'subject_total' => $part['total'],
                    'asked' => $answers->count(), 'total' => array_sum(array_column($d->plan, 'total')),
                ],
            ];
        }

        return null;
    }

    /** The closest level to the one wanted, from the chapter checked least so far. */
    private function pick(int $subjectId, int $level, array $exclude, array $perUnit): ?Question
    {
        $pool = $this->pool($subjectId)->whereNotIn('id', $exclude);
        if ($pool->isEmpty()) {
            return null;
        }
        $units = Unit::query()->where('subject_id', $subjectId)->orderBy('position')->pluck('id');
        $best = $pool->sortBy(fn ($q) => [
            abs($q->level - $level) * 100 + ($perUnit[$q->unit_id] ?? 0) * 10 + ($q->level < $level ? 1 : 0),
            $units->search($q->unit_id),
            random_int(0, 1000),
        ])->first();

        return Question::find($best->id);
    }

    public function answer(Diagnostic $d, array $data): array
    {
        if ($d->status === 'completed') {
            throw ValidationException::withMessages(['question_id' => 'This check is already complete.']);
        }
        $expected = $this->next($d);
        if (! $expected || $expected['question']['id'] !== (int) $data['question_id']) {
            throw ValidationException::withMessages(['question_id' => 'Please answer the question on screen.']);
        }
        $q = Question::with('topic.unit')->findOrFail($data['question_id']);
        $skipped = (bool) ($data['skipped'] ?? false);
        DiagnosticAnswer::create([
            'diagnostic_id' => $d->id, 'question_id' => $q->id, 'subject_id' => $q->topic->unit->subject_id, 'unit_id' => $q->topic->unit_id,
            'level' => $q->level, 'answer' => $skipped ? null : ($data['answer'] ?? null), 'skipped' => $skipped,
            'correct' => ! $skipped && self::isCorrect($q, $data['answer'] ?? null), 'seconds' => min(900, (int) ($data['seconds'] ?? 0)),
        ]);
        $d->increment('seconds_used', min(900, (int) ($data['seconds'] ?? 0)));
        $next = $this->next($d->fresh());
        if (! $next) {
            $this->complete($d->fresh());
        }

        return ['done' => ! $next, 'next' => $next];
    }

    public static function isCorrect(Question $q, mixed $answer): bool
    {
        return match ($q->answer_type) {
            'single', 'match' => is_string($answer) && $answer === $q->correctKey(),
            'multiple' => is_array($answer) && collect($answer)->map(fn ($a) => (string) $a)->sort()->implode(',') === $q->correctKey(),
            default => is_numeric($answer) && abs((float) $answer - (float) $q->numerical_answer) <= max((float) $q->tolerance, 1e-6),
        };
    }

    /** Builds the starting map and marks the check complete. */
    public function complete(Diagnostic $d): Diagnostic
    {
        $answers = $d->answers()->get();
        $subjects = [];
        foreach ($d->plan as $part) {
            $units = Unit::query()->where('subject_id', $part['subject_id'])->orderBy('position')->get(['id', 'label', 'title']);
            $rows = $units->map(function (Unit $u) use ($answers) {
                $mine = $answers->where('unit_id', $u->id);
                $bestCorrect = (int) $mine->where('correct', true)->max('level');

                return ['unit_id' => $u->id, 'title' => trim(($u->label ? $u->label.' · ' : '').$u->title), 'state' => match (true) {
                    $mine->isEmpty() => 'not_checked',
                    $bestCorrect >= 3 || ($bestCorrect >= 2 && $mine->where('correct', false)->isEmpty()) => 'strong',
                    $bestCorrect >= 1 => 'building',
                    default => 'new',
                }];
            });
            $subjects[] = ['subject' => $part['name'], 'units' => $rows->values()->all(), 'counts' => $rows->countBy('state')->all()];
        }
        $all = collect($subjects)->flatMap(fn ($s) => collect($s['units'])->map(fn ($u) => $u + ['subject' => $s['subject']]));
        $strong = $all->where('state', 'strong')->take(3)->values();
        $focus = $all->where('state', 'building')->take(3)->concat($all->where('state', 'new')->take(1))->values();
        if ($focus->isEmpty()) {
            $focus = $all->where('state', 'not_checked')->take(3)->values();
        }
        $opening = $strong->isNotEmpty()
            ? 'Great start! You already know '.$strong->pluck('title')->map(fn ($t) => preg_replace('/^.*· /', '', $t))->join(', ', ' and ').' well.'
            : 'Great start! Every question you tried today shows us exactly where to begin with you.';

        $d->update(['status' => 'completed', 'completed_at' => now(), 'current_question_id' => null, 'result' => [
            'message' => $opening.' We have built your first week around what will help you most.',
            'subjects' => $subjects,
            'first_week' => $focus->map(fn ($u) => ['unit_id' => $u['unit_id'], 'subject' => $u['subject'], 'title' => $u['title'], 'why' => $u['state'] === 'building' ? 'You are close: a little practice makes this strong.' : 'A fresh chapter: we start from the basics, step by step.'])->all(),
        ]]);

        return $d;
    }
}
