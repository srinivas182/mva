<?php

namespace App\Services\College;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchFaculty;
use App\Models\BatchFocus;
use App\Models\BatchStudent;
use App\Models\BatchTest;
use App\Models\BatchTrap;
use App\Models\Exam;
use App\Models\Mistake;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\TestResponse;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Mastery;
use App\Services\Learning\Planner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Sprint 10B: what a lecturer sees and does for a batch. Only students who agreed to the batch
 * are counted; only the items HQ leaves on (Batches::sees) are shown; nothing about wellbeing,
 * Ask Mayura or notes; and never a list of students sorted by marks — the batch is a heatmap and
 * each student has their own page.
 */
class Faculty
{
    public const QUIET_DAYS = 3;

    public function __construct(private readonly Mastery $mastery, private readonly Planner $planner) {}

    /** @return Collection<int, Batch> */
    public function batches(User $faculty): Collection
    {
        return Batch::query()->whereIn('id', BatchFaculty::query()->where('user_id', $faculty->id)->pluck('batch_id'))->where('active', true)->orderBy('name')->get();
    }

    /** @return Collection<int, Unit> the chapters this lecturer teaches in this batch (their subjects, or all of the batch's exams) */
    public function units(User $faculty, Batch $batch): Collection
    {
        $subjectIds = BatchFaculty::query()->where('user_id', $faculty->id)->where('batch_id', $batch->id)->pluck('subject_id');
        $exams = match ($batch->exam_choice) {
            'neet' => ['neet-ug'], 'jee' => ['jee-main', 'jee-advanced'], default => ['neet-ug', 'jee-main', 'jee-advanced'],
        };
        $subjects = $subjectIds->contains(null)
            ? Subject::query()->whereIn('exam_id', Exam::query()->whereIn('code', $exams)->pluck('id'))->pluck('id')
            : $subjectIds;

        return Unit::query()->with('subject:id,name')->whereIn('subject_id', $subjects)->orderBy('subject_id')->orderBy('position')->get();
    }

    public function home(User $faculty, Batch $batch): array
    {
        return Cache::remember("faculty-home:{$faculty->id}:{$batch->id}:".Cache::get('college.settings.v', 0), 300, fn () => $this->buildHome($faculty, $batch));
    }

    private function buildHome(User $faculty, Batch $batch): array
    {
        $ids = $batch->activeStudentIds();
        $units = $this->units($faculty, $batch);
        $unitIds = $units->pluck('id')->all();
        $students = Student::query()->whereIn('id', $ids)->get();
        $sees = Batches::sees();

        // Heatmap: for each chapter, how many students are in each mastery state.
        $states = [];
        foreach ($students as $s) {
            foreach ($this->mastery->states($s, $unitIds) as $u => $st) {
                $states[$u][$st['state']] = ($states[$u][$st['state']] ?? 0) + 1;
            }
        }
        $heatmap = $units->map(fn (Unit $u) => [
            'unit_id' => $u->id, 'title' => $u->title, 'subject' => $u->subject?->name,
            'states' => array_merge(array_fill_keys(Mastery::STATES, 0), $states[$u->id] ?? []),
        ])->values()->all();
        $covered = collect($heatmap)->filter(fn ($r) => $students->count() && ($students->count() - $r['states']['not_started']) / $students->count() >= 0.5)->count();

        $since = now()->subDays(7);
        $activeWeek = $this->studyDays($ids, $since)->filter(fn ($d) => $d > 0)->count();

        return [
            'students' => $students->count(),
            'active_week' => $activeWeek,
            'coverage' => ['covered' => $covered, 'chapters' => count($heatmap)],
            'heatmap' => isset($sees['weak']) || isset($sees['practice']) ? $heatmap : [],
            'missed' => isset($sees['mistakes']) ? $this->mostMissed($ids, $unitIds, $since) : [],
            'nudge' => $this->needsNudge($batch, $students, $unitIds),
        ];
    }

    /** @return Collection<int, int> student id => days with any study in the window */
    public function studyDays(array $ids, $since, $until = null): Collection
    {
        $until ??= now();
        $practice = PracticeAttempt::query()->whereIn('student_id', $ids)->whereBetween('created_at', [$since, $until])->get(['student_id', 'created_at'])
            ->map(fn ($a) => [$a->student_id, $a->created_at->timezone('Asia/Kolkata')->toDateString()]);
        $tasks = PlanTask::query()->whereIn('student_id', $ids)->where('status', 'done')->whereBetween('done_at', [$since, $until])->get(['student_id', 'done_at'])
            ->map(fn ($t) => [$t->student_id, $t->done_at->timezone('Asia/Kolkata')->toDateString()]);
        $days = $practice->concat($tasks)->unique(fn ($x) => $x[0].'|'.$x[1])->groupBy(0)->map->count();

        return collect($ids)->mapWithKeys(fn ($id) => [$id => (int) ($days[$id] ?? 0)]);
    }

    /** The batch's most-missed questions this week, with the wrong option most of them chose. */
    public function mostMissed(array $ids, array $unitIds, $since, int $limit = 10): array
    {
        $rows = PracticeAttempt::query()->whereIn('student_id', $ids)->whereIn('unit_id', $unitIds)->where('created_at', '>=', $since)->where('skipped', false)
            ->get(['question_id', 'student_id', 'correct', 'answer'])
            ->concat(TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
                ->join('questions', 'questions.id', '=', 'test_responses.question_id')->join('topics', 'topics.id', '=', 'questions.topic_id')
                ->whereIn('test_attempts.student_id', $ids)->whereIn('topics.unit_id', $unitIds)->where('test_attempts.status', 'submitted')
                ->where('test_attempts.submitted_at', '>=', $since)->whereNotNull('test_responses.answer')
                ->get(['test_responses.question_id', 'test_attempts.student_id', 'test_responses.correct', 'test_responses.answer']));
        $stats = $rows->groupBy('question_id')->map(function (Collection $g, $qid) {
            $wrong = $g->filter(fn ($r) => ! $r->correct);
            // Practice answers are stored as {"value": …}; a multiple-correct value is a list of letters.
            $choice = $wrong->map(function ($r) {
                $v = is_array($r->answer) && array_key_exists('value', $r->answer) ? $r->answer['value'] : $r->answer;

                return is_array($v) ? implode(',', array_map('strval', $v)) : (string) $v;
            })->countBy()->sortDesc();

            return ['question_id' => (int) $qid, 'tried' => $g->pluck('student_id')->unique()->count(), 'wrong' => $wrong->pluck('student_id')->unique()->count(), 'choice' => $choice->keys()->first()];
        })->filter(fn ($s) => $s['wrong'] >= 2 && $s['wrong'] / max(1, $s['tried']) >= 0.4)->sortByDesc(fn ($s) => [$s['wrong'] / max(1, $s['tried']), $s['wrong']])->take($limit);
        $questions = Question::query()->with('topic.unit:id,title')->whereIn('id', $stats->keys())->get()->keyBy('id');

        return $stats->map(function ($s) use ($questions) {
            $q = $questions[$s['question_id']] ?? null;
            $opt = collect($q?->options ?? [])->firstWhere('label', $s['choice']);

            return $s + ['stem' => (string) $q?->stem, 'chapter' => $q?->topic?->unit?->title, 'tempting' => $opt['text'] ?? $s['choice'],
                'why' => $opt['why_wrong'] ?? $opt['rationale'] ?? null];
        })->values()->all();
    }

    /** Students who need a nudge this week, each with the reason (never a ranking). */
    public function needsNudge(Batch $batch, Collection $students, array $unitIds): array
    {
        $ids = $students->pluck('id')->all();
        $days = $this->studyDays($ids, now()->subDays(self::QUIET_DAYS));
        $stuck = PracticeAttempt::query()->whereIn('student_id', $ids)->whereIn('unit_id', $unitIds)->where('created_at', '>=', now()->subDays(7))
            ->get(['student_id', 'unit_id', 'correct'])->groupBy(fn ($a) => $a->student_id.'|'.$a->unit_id)
            ->filter(fn ($g) => $g->count() >= 8 && $g->where('correct', true)->count() / $g->count() < 0.4)->keys()
            ->map(fn ($k) => array_map('intval', explode('|', $k)));
        $unitTitles = Unit::query()->whereIn('id', $stuck->pluck(1))->pluck('title', 'id');
        $missed = BatchTest::query()->where('batch_id', $batch->id)->where('closes_at', '<', now())->where('closes_at', '>=', now()->subDays(7))->get()
            ->flatMap(fn (BatchTest $t) => collect($ids)->diff(TestAttempt::query()->where('batch_test_id', $t->id)->pluck('student_id'))->map(fn ($id) => [$id, $t->title]));

        $out = [];
        foreach ($students as $s) {
            $why = [];
            if (($days[$s->id] ?? 0) === 0) {
                $why[] = 'No study in the last '.self::QUIET_DAYS.' days';
            }
            foreach ($stuck->where(0, $s->id) as [, $u]) {
                $why[] = 'Stuck on '.($unitTitles[$u] ?? 'a chapter');
            }
            foreach ($missed->where(0, $s->id) as [, $title]) {
                $why[] = 'Missed '.$title;
            }
            if ($why) {
                $out[] = ['id' => $s->id, 'name' => $s->name ?: 'Student', 'why' => $why];
            }
        }

        return collect($out)->sortBy('name')->values()->all();
    }

    /** One student's learning, as the lecturer may see it. No comparison with classmates. */
    public function student(User $faculty, Batch $batch, Student $student): array
    {
        abort_unless(in_array($student->id, $batch->activeStudentIds(), true), 404);
        $sees = Batches::sees();
        $units = $this->units($faculty, $batch);
        $states = $this->mastery->states($student, $units->pluck('id')->all());

        return [
            'name' => $student->name ?: 'Student',
            'chapters' => isset($sees['practice']) || isset($sees['weak']) ? $units->map(fn (Unit $u) => ['title' => $u->title, 'subject' => $u->subject?->name,
                'state' => $states[$u->id]['state'] ?? 'not_started', 'level' => $states[$u->id]['level'] ?? null])->values()->all() : [],
            'tests' => isset($sees['tests']) ? TestAttempt::query()->where('student_id', $student->id)->where('status', 'submitted')->latest('submitted_at')->limit(10)->get()
                ->map(fn (TestAttempt $t) => ['title' => $t->title, 'score' => $t->score, 'max' => $t->max_score, 'on' => $t->submitted_at?->timezone('Asia/Kolkata')->format('d M'),
                    'batch' => (bool) $t->batch_test_id])->all() : [],
            'mistakes' => isset($sees['mistakes']) ? Mistake::query()->where('student_id', $student->id)->where('status', 'open')->whereIn('unit_id', $units->pluck('id'))
                ->get()->countBy(fn ($m) => $m->cause ?: 'not_sorted')->all() : [],
            'study_days_14' => isset($sees['study_days']) ? ($this->studyDays([$student->id], now()->subDays(14))[$student->id] ?? 0) : null,
        ];
    }

    /** Puts a chapter into every batch student's plan this week, with the lecturer's reason. */
    public function focus(User $faculty, Batch $batch, Unit $unit): BatchFocus
    {
        abort_unless($this->units($faculty, $batch)->contains('id', $unit->id), 422);
        $reached = 0;
        foreach (Student::query()->whereIn('id', $batch->activeStudentIds())->get() as $s) {
            $reached += count($this->planner->focus($s, [$unit->id], 'Your lecturer suggests: '.$unit->title));
        }
        $f = BatchFocus::query()->create(['batch_id' => $batch->id, 'unit_id' => $unit->id, 'week_of' => CarbonImmutable::now('Asia/Kolkata')->startOfWeek()->toDateString(),
            'students' => $reached, 'set_by' => $faculty->id]);
        AuditLog::record('batch.focus', $batch, ['unit_id' => $unit->id, 'students' => $reached], 'user', $faculty->id);

        return $f;
    }

    public function trap(User $faculty, Batch $batch, Question $question, ?string $note): BatchTrap
    {
        $week = CarbonImmutable::now('Asia/Kolkata')->startOfWeek()->toDateString();

        return BatchTrap::query()->updateOrCreate(['batch_id' => $batch->id, 'week_of' => $week], ['question_id' => $question->id, 'note' => $note, 'set_by' => $faculty->id]);
    }

    /** The trap a student's lecturer picked this week, for the night tip (Sprint 10B). */
    public static function trapFor(Student $student, CarbonImmutable $day): ?BatchTrap
    {
        $batchIds = BatchStudent::query()->where('student_id', $student->id)->where('status', 'active')->pluck('batch_id');

        return BatchTrap::query()->with('question:id,stem')->whereIn('batch_id', $batchIds)->where('week_of', $day->startOfWeek()->toDateString())->latest('id')->first();
    }
}
