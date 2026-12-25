<?php

namespace App\Services\Outcomes;

use App\Models\BatchStudent;
use App\Models\Pilot;
use App\Models\PilotStudent;
use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\StudyAlert;
use App\Models\StudyDay;
use App\Models\Subscription;
use App\Models\TestAttempt;
use App\Models\Tip;
use App\Models\WellbeingCheckin;
use App\Services\Learning\Mastery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 15B: is MVA working for students? Time on task first (the Mindspark evaluations found
 * learning gains followed time on the platform), then mastery, ladder health, readiness and how
 * students come back after a quiet spell. Groups only: never a ranking of students, and from
 * wellbeing only whether students check in, never what they wrote.
 */
class Outcomes
{
    /** Mastery is worked out per student; above this many, a fixed sample is used and labelled. */
    public const MASTERY_SAMPLE = 300;

    public function __construct(private readonly Mastery $mastery) {}

    /**
     * The students in view. Filters: exam (neet, jee), partner (college), sponsor, cohort (month joined, YYYY-MM), ids (a pilot's students).
     *
     * @return Collection<int, int>
     */
    public function students(array $f = []): Collection
    {
        $q = StudentProfile::query()->whereNotNull('onboarded_at');
        if (! empty($f['exam'])) {
            $q->whereIn('exam_choice', [$f['exam'], 'both']);
        }
        if (! empty($f['cohort'])) {
            $start = CarbonImmutable::parse($f['cohort'].'-01', 'Asia/Kolkata');
            $q->whereBetween('onboarded_at', [$start->utc(), $start->endOfMonth()->utc()]);
        }
        if (! empty($f['partner'])) {
            $q->whereIn('student_id', BatchStudent::query()->where('status', 'active')
                ->whereIn('batch_id', fn ($b) => $b->select('id')->from('batches')->where('partner_id', (int) $f['partner']))->select('student_id'));
        }
        if (! empty($f['sponsor'])) {
            $q->whereIn('student_id', Subscription::query()->whereIn('sponsorship_id', fn ($s) => $s->select('id')->from('sponsorships')->where('sponsor_id', (int) $f['sponsor']))->select('student_id'));
        }
        if (isset($f['ids'])) {
            $q->whereIn('student_id', $f['ids'] ?: [0]);
        } else { // Sprint 15D: demo pilot students never count in real outcomes
            $q->whereNotIn('student_id', PilotStudent::query()->whereIn('pilot_id', Pilot::query()->where('demo', true)->select('id'))->select('student_id'));
        }
        $q->whereNotIn('student_id', Student::query()->where('expert_reviewer', true)->select('id')); // Sprint 17A: experts are not students

        return $q->pluck('student_id');
    }

    /** Seven-day windows ending today (India), oldest first. */
    public function weeks(int $n, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        return collect(range($n - 1, 0))->map(fn ($i) => ['from' => $today->subDays(7 * $i + 6), 'to' => $today->subDays(7 * $i)])->all();
    }

    public static function median(array $values): ?float
    {
        if (! $values) {
            return null;
        }
        sort($values);
        $n = count($values);

        return $n % 2 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }

    public function report(array $f = [], int $weeks = 8, ?CarbonImmutable $today = null): array
    {
        $ids = $this->students($f)->all();
        $w = $this->weeks($weeks, $today);
        $from = $w[0]['from'];
        $to = end($w)['to'];
        $days = StudyDay::query()->whereIn('student_id', $ids ?: [0])->whereBetween('day', [$from->toDateString(), $to->toDateString().' 23:59:59'])->get();

        $weekly = collect($w)->map(function ($wk) use ($days, $ids) {
            $in = $days->filter(fn (StudyDay $d) => $d->day->betweenIncluded($wk['from']->startOfDay(), $wk['to']->endOfDay()));
            $byStudent = $in->groupBy('student_id');
            $minutes = collect($ids)->map(fn ($id) => (int) ($byStudent->get($id)?->sum(fn (StudyDay $d) => $d->minutes()) ?? 0))->all();
            $activeDays = collect($ids)->map(fn ($id) => $byStudent->get($id)?->filter(fn (StudyDay $d) => $d->minutes() >= 5)->count() ?? 0);
            $n = max(1, count($ids));

            return [
                'week' => $wk['from']->format('j M'),
                'active' => $activeDays->filter(fn ($d) => $d > 0)->count(),
                'four_plus_pct' => (int) round(100 * $activeDays->filter(fn ($d) => $d >= 4)->count() / $n),
                'median_minutes' => (int) round(self::median($minutes) ?? 0),
                'median_minutes_active' => (int) round(self::median(array_values(array_filter($minutes))) ?? 0),
            ];
        })->values()->all();

        return [
            'students' => count($ids),
            'weeks' => $weekly,
            'latest' => end($weekly) ?: null,
            'ladder' => $this->ladder($ids, $from, $to),
            'mastery' => $this->masteryMovement($ids, $from, $to),
            'readiness' => $this->readiness($ids, $w),
            'comeback' => $this->comeback($days, $ids),
            'habits' => $this->habits($ids, $from, $to, $days),
            'alerts' => StudyAlert::query()->whereIn('student_id', $ids ?: [0])->whereNull('resolved_at')->count(),
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ];
    }

    /** Accuracy at each level of the ladder: healthy is roughly 55–85%. */
    private function ladder(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = PracticeAttempt::query()->whereIn('student_id', $ids ?: [0])->where('skipped', false)
            ->whereBetween('created_at', [$from->utc(), $to->endOfDay()->utc()])
            ->selectRaw('level, count(*) as n, sum(case when correct then 1 else 0 end) as right_n')->groupBy('level')->orderBy('level')->get();

        return $rows->map(fn ($r) => ['level' => (int) $r->level, 'answers' => (int) $r->n, 'accuracy' => (int) round(100 * $r->right_n / max(1, $r->n)),
            'health' => $r->n < 20 ? 'few' : ($r->right_n / $r->n > 0.85 ? 'easy' : ($r->right_n / $r->n < 0.55 ? 'hard' : 'ok'))])->values()->all();
    }

    /** Chapters the students worked on in the period: how many were strong (or mastered) at the start, and how many are now. */
    private function masteryMovement(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $touched = PracticeAttempt::query()->whereIn('student_id', $ids ?: [0])->whereBetween('created_at', [$from->utc(), $to->endOfDay()->utc()])
            ->whereNotNull('unit_id')->distinct()->get(['student_id', 'unit_id'])->groupBy('student_id');
        $sample = $touched->keys()->sort()->values();
        $sampled = $sample->count() > self::MASTERY_SAMPLE;
        $sample = $sample->take(self::MASTERY_SAMPLE);
        $strong = ['strong', 'mastered'];
        $inProgress = 0;
        $reached = 0;
        $chapters = 0;
        foreach (Student::query()->whereIn('id', $sample)->get() as $s) {
            $units = $touched[$s->id]->pluck('unit_id')->unique()->values()->all();
            $before = $this->mastery->states($s, $units, [], $from->utc());
            $now = $this->mastery->states($s, $units, [], $to->endOfDay()->utc());
            foreach ($units as $u) {
                $chapters++;
                if (! in_array($before[$u]['state'] ?? 'not_started', $strong, true)) {
                    $inProgress++;
                    if (in_array($now[$u]['state'] ?? 'not_started', $strong, true)) {
                        $reached++;
                    }
                }
            }
        }

        return ['chapters' => $chapters, 'in_progress' => $inProgress, 'reached_strong' => $reached,
            'reached_pct' => $inProgress ? (int) round(100 * $reached / $inProgress) : null, 'students' => $sample->count(), 'sampled' => $sampled];
    }

    /** Average mock and mini-mock score (percent of full marks) by week. */
    private function readiness(array $ids, array $weeks): array
    {
        $tests = TestAttempt::query()->whereIn('student_id', $ids ?: [0])->whereIn('kind', ['mock', 'mini_mock'])->where('status', 'submitted')
            ->whereBetween('submitted_at', [$weeks[0]['from']->utc(), end($weeks)['to']->endOfDay()->utc()])->get(['submitted_at', 'score', 'max_score']);

        return collect($weeks)->map(function ($wk) use ($tests) {
            $in = $tests->filter(fn ($t) => $t->submitted_at->between($wk['from']->utc(), $wk['to']->endOfDay()->utc()));

            return ['week' => $wk['from']->format('j M'), 'papers' => $in->count(),
                'avg_pct' => $in->isNotEmpty() ? (int) round(100 * $in->avg(fn ($t) => max(0, $t->score) / max(1, $t->max_score))) : null];
        })->values()->all();
    }

    /** After a quiet spell (3+ days without study), how soon students come back. */
    private function comeback(Collection $days, array $ids): array
    {
        $gaps = [];
        foreach ($days->filter(fn (StudyDay $d) => $d->minutes() >= 5)->groupBy('student_id') as $rows) {
            $dates = $rows->map(fn (StudyDay $d) => $d->day)->sort()->values();
            for ($i = 1; $i < $dates->count(); $i++) {
                $gap = (int) $dates[$i - 1]->diffInDays($dates[$i]) - 1;
                if ($gap >= 3) {
                    $gaps[] = $gap;
                }
            }
        }

        return ['spells' => count($gaps), 'back_within_week_pct' => $gaps ? (int) round(100 * count(array_filter($gaps, fn ($g) => $g <= 7)) / count($gaps)) : null,
            'median_days' => self::median($gaps)];
    }

    /** Tips and check-ins: whether students open their tips, and whether those who do study on more days. */
    private function habits(array $ids, CarbonImmutable $from, CarbonImmutable $to, Collection $days): array
    {
        $tips = Tip::query()->whereIn('student_id', $ids ?: [0])->whereBetween('day', [$from->toDateString(), $to->toDateString()])->get(['student_id', 'read_at']);
        $readers = $tips->groupBy('student_id')->filter(fn ($g) => $g->whereNotNull('read_at')->count() >= $g->count() / 2)->keys();
        $activeDays = $days->filter(fn (StudyDay $d) => $d->minutes() >= 5)->groupBy('student_id')->map->count();
        $weeks = max(1, (int) ceil(($from->diffInDays($to) + 1) / 7));
        $avg = fn ($group) => $group->isNotEmpty() ? round($group->avg(fn ($id) => ($activeDays[$id] ?? 0) / $weeks), 1) : null;
        $withTips = $tips->pluck('student_id')->unique();
        $checkins = WellbeingCheckin::query()->whereIn('student_id', $ids ?: [0])->whereBetween('day', [$from->toDateString(), $to->toDateString()])->distinct()->count('student_id');

        return [
            'tips_sent' => $tips->count(), 'tips_read_pct' => $tips->count() ? (int) round(100 * $tips->whereNotNull('read_at')->count() / $tips->count()) : null,
            'days_a_week_readers' => $avg($readers), 'days_a_week_others' => $avg($withTips->diff($readers)),
            'checkin_pct' => $ids ? (int) round(100 * $checkins / count($ids)) : null,
        ];
    }
}
