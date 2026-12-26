<?php

namespace App\Services\College;

use App\Models\Batch;
use App\Models\BatchQuestion;
use App\Models\BatchQuestionAnswer;
use App\Models\CollegeSession;
use App\Models\LessonProgress;
use App\Models\Partner;
use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Services\Admission\Certificates;
use App\Services\Learning\Skills;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Sprint 23D: the principal's (or HOD's) dashboard and monthly report for the college. Only
 * students who agreed to their batch count. It shows learning, not fees: who is active, effort
 * week by week, readiness by exam and subject, the weakest chapters, mocks, certificates for
 * admission, the college's own sessions and the question of the day. Never wellbeing, never
 * names in a ranking: batches and the whole college only.
 */
class Principal
{
    public function __construct(private readonly Effort $effort, private readonly Skills $skills, private readonly Tests $tests, private readonly Certificates $certificates) {}

    /** @return array<int, int> agreed, active student ids across the college's batches */
    public function studentIds(Partner $college): array
    {
        return Batch::query()->where('partner_id', $college->id)->where('active', true)->get()->flatMap(fn (Batch $b) => $b->activeStudentIds())->unique()->values()->all();
    }

    public function report(Partner $college, ?string $month = null): array
    {
        $start = $month ? CarbonImmutable::parse($month.'-01', 'Asia/Kolkata')->startOfMonth() : CarbonImmutable::now('Asia/Kolkata')->startOfMonth();

        return Cache::remember("principal:{$college->id}:{$start->format('Y-m')}", 900, fn () => $this->build($college, $start));
    }

    private function build(Partner $college, CarbonImmutable $start): array
    {
        $end = $start->endOfMonth();
        $ids = $this->studentIds($college);
        $u = [$start->utc(), $end->utc()];

        // Active days per student this month (practice, lessons, tests).
        $days = collect()
            ->concat(PracticeAttempt::query()->whereIn('student_id', $ids)->whereBetween('created_at', $u)->get(['student_id', 'created_at'])->map(fn ($r) => [$r->student_id, $r->created_at]))
            ->concat(LessonProgress::query()->whereIn('student_id', $ids)->whereBetween('updated_at', $u)->get(['student_id', 'updated_at'])->map(fn ($r) => [$r->student_id, $r->updated_at]))
            ->concat(TestAttempt::query()->whereIn('student_id', $ids)->where('status', 'submitted')->whereBetween('submitted_at', $u)->get(['student_id', 'submitted_at'])->map(fn ($r) => [$r->student_id, $r->submitted_at]))
            ->map(fn ($x) => [$x[0], CarbonImmutable::parse($x[1])->timezone('Asia/Kolkata')->toDateString()])->unique(fn ($x) => $x[0].'|'.$x[1])
            ->groupBy(0)->map->count();

        // Effort trend: the last six weeks up to the month's end (or today, for the current month).
        $last = $end->min(CarbonImmutable::now('Asia/Kolkata'));
        $weeks = collect(range(5, 0))->map(function ($n) use ($ids, $last) {
            [$from, $to] = Effort::week($last->subWeeks($n));
            $e = $ids ? $this->effort->effort($ids, $from, $to) : collect();
            $active = $e->filter(fn ($x) => $x['solved'] > 0)->count();

            return ['week_of' => $from->toDateString(), 'active' => $active, 'per_active' => $active ? round($e->sum('solved') / $active, 1) : 0];
        })->values()->all();

        // Readiness by exam and subject (each student's own exams).
        $byExam = [];
        foreach (Student::query()->with('profile')->whereIn('id', $ids)->get() as $s) {
            foreach ($this->tests->exams($s) as $exam) {
                $r = $this->skills->forExam($s, $exam);
                $byExam[$exam->name]['readiness'][] = $r['readiness'];
                foreach ($r['chapters'] as $c) {
                    $byExam[$exam->name]['subjects'][$c['subject']][] = $c['score'];
                    $byExam[$exam->name]['chapters'][$c['chapter']][] = $c['score'];
                }
            }
        }
        $readiness = collect($byExam)->map(fn ($x, $name) => [
            'exam' => $name, 'students' => count($x['readiness'] ?? []), 'readiness' => (int) round(collect($x['readiness'] ?? [])->avg() ?? 0),
            'subjects' => collect($x['subjects'] ?? [])->map(fn ($v, $sub) => ['subject' => $sub, 'score10' => round((collect($v)->avg() ?? 0) / 10, 1)])->values()->all(),
            'weakest' => collect($x['chapters'] ?? [])->map(fn ($v, $ch) => ['chapter' => $ch, 'score10' => round((collect($v)->avg() ?? 0) / 10, 1)])->sortBy('score10')->take(5)->values()->all(),
        ])->values()->all();

        $mocks = TestAttempt::query()->whereIn('student_id', $ids)->whereIn('kind', ['mock', 'mini_mock'])->where('status', 'submitted')->whereBetween('submitted_at', $u)->get(['student_id']);
        $class12 = Student::query()->with('profile')->whereIn('id', $ids)->get()->filter(fn ($s) => in_array($s->profile?->class_level, ['class_12', 'repeater'], true));
        $certs = $class12->map(fn ($s) => $this->certificates->checklist($s))->filter(fn ($c) => $c['answered']);
        $batches = Batch::query()->where('partner_id', $college->id)->where('active', true)->orderBy('name')->get();
        $qotd = BatchQuestion::query()->whereIn('batch_id', $batches->pluck('id'))->whereBetween('day', [$start->toDateString(), $end->toDateString()])->get();
        $qotdAnswers = BatchQuestionAnswer::query()->whereIn('batch_question_id', $qotd->pluck('id'))->count();
        $qotdPossible = $qotd->sum(fn ($q) => count($batches->firstWhere('id', $q->batch_id)?->activeStudentIds() ?? []));

        return [
            'college' => $college->name,
            'month' => $start->format('F Y'),
            'month_key' => $start->format('Y-m'),
            'students' => count($ids),
            'active' => $days->count(),
            'regular' => $days->filter(fn ($n) => $n >= 12)->count(),
            'weeks' => $weeks,
            'readiness' => $readiness,
            'mocks' => ['taken' => $mocks->count(), 'students' => $mocks->pluck('student_id')->unique()->count()],
            'certificates' => ['class12' => $class12->count(), 'answered' => $certs->count(), 'all_ready' => $certs->filter(fn ($c) => $c['ready'] >= $c['total'])->count()],
            'sessions' => CollegeSession::query()->whereIn('batch_id', $batches->pluck('id'))->where('status', 'done')->whereBetween('starts_at', $u)->count(),
            'qotd' => ['days' => $qotd->count(), 'answer_rate' => $qotdPossible ? (int) round(100 * $qotdAnswers / $qotdPossible) : null],
            'batches' => $batches->map(function (Batch $b) use ($u) {
                $bids = $b->activeStudentIds();
                $solved = $bids ? PracticeAttempt::query()->whereIn('student_id', $bids)->where('skipped', false)->whereBetween('created_at', $u)->count() : 0;

                return ['name' => $b->name, 'students' => count($bids), 'per_student' => $bids ? round($solved / count($bids), 1) : 0];
            })->values()->all(),
            'never' => __('principal.never'),
        ];
    }
}
