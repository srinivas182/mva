<?php

namespace App\Services\Partners;

use App\Models\Partner;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Sponsorship;
use App\Models\Subscription;
use App\Models\TestAttempt;
use App\Services\College\Faculty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 11C: what a sponsor sees. College totals only: no names, no ranks and never wellbeing.
 * Learning figures appear only once at least 10 sponsored students have started, so no one
 * student can be picked out.
 */
class Impact
{
    public const MIN_GROUP = 10;

    public function __construct(private readonly Faculty $faculty) {}

    /** @return list<int> students covered by these sponsorships */
    private function studentIds(Collection $sponsorshipIds): array
    {
        return Subscription::query()->whereIn('sponsorship_id', $sponsorshipIds)->distinct()->pluck('student_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Totals for a group of students between two dates. */
    public function figures(array $ids, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $to ??= CarbonImmutable::now();
        $from ??= $to->subDays(28);
        $n = count($ids);
        $base = ['students' => $n, 'shown' => $n >= self::MIN_GROUP];
        if (! $base['shown']) {
            return $base;
        }
        $week = $this->faculty->studyDays($ids, $to->subDays(7), $to);
        $days = $this->faculty->studyDays($ids, $from, $to);
        $attempts = PracticeAttempt::query()->whereIn('student_id', $ids)->whereBetween('created_at', [$from, $to])->where('skipped', false);
        $answered = (clone $attempts)->count();
        $right = (clone $attempts)->where('correct', true)->count();
        $weeks = max(1, (int) round($from->diffInDays($to) / 7));
        $tests = TestAttempt::query()->whereIn('student_id', $ids)->where('status', 'submitted')->whereBetween('submitted_at', [$from, $to])->get(['score', 'max_score', 'submitted_at']);
        $pct = fn (Collection $t) => $t->sum('max_score') > 0 ? round(100 * $t->sum('score') / $t->sum('max_score')) : null;
        $sorted = $tests->sortBy('submitted_at')->values();
        $half = intdiv($sorted->count(), 2);

        return $base + [
            'active_week' => collect($week)->filter()->count(),
            'study_days_per_week' => round(collect($days)->sum() / max(1, $n) / $weeks, 1),
            'hours' => (int) round(PracticeSession::query()->whereIn('student_id', $ids)->whereBetween('updated_at', [$from, $to])->sum('seconds') / 3600),
            'questions' => $answered,
            'right_pct' => $answered ? (int) round(100 * $right / $answered) : null,
            'tests' => $tests->count(),
            'test_pct_first' => $half ? $pct($sorted->take($half)) : null,
            'test_pct_latest' => $half ? $pct($sorted->slice($half)) : null,
        ];
    }

    public function forSponsor(Partner $sponsor): array
    {
        $all = Sponsorship::query()->with('college')->where('sponsor_id', $sponsor->id)->whereIn('status', ['active', 'ended'])->get();

        return [
            'min_group' => self::MIN_GROUP,
            'total' => $this->figures($this->studentIds($all->pluck('id'))),
            'colleges' => $all->groupBy('college_id')->map(fn ($g) => ['college' => $g->first()->college?->name, 'year' => $g->pluck('academic_year')->unique()->implode(', ')]
                + $this->figures($this->studentIds($g->pluck('id'))))->values()->all(),
        ];
    }

    /** Month-by-month, for the year-end report. */
    public function monthly(Sponsorship $s): array
    {
        $ids = $this->studentIds(collect([$s->id]));
        $out = [];
        $m = CarbonImmutable::parse($s->starts_on)->startOfMonth();
        $end = CarbonImmutable::parse(min($s->ends_on, now()));
        while ($m->lte($end)) {
            $out[] = ['month' => $m->format('M Y')] + $this->figures($ids, $m, $m->endOfMonth()->min(CarbonImmutable::now()));
            $m = $m->addMonth();
        }

        return $out;
    }

    public function forSponsorship(Sponsorship $s): array
    {
        return $this->figures($this->studentIds(collect([$s->id])), CarbonImmutable::parse($s->starts_on), CarbonImmutable::now()->min($s->endsAt()));
    }
}
