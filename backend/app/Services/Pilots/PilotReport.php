<?php

namespace App\Services\Pilots;

use App\Models\Issue;
use App\Models\Pilot;
use App\Models\PilotStudent;
use App\Models\StudyDay;
use App\Services\Outcomes\Outcomes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 15D: the pilot analysis. Every number answers a question decided before the pilot
 * began: did students learn (baseline to endline, against the comparison group), did it
 * follow time on task, which locked criteria were met, who stopped and when, what students,
 * parents and lecturers said, and what went wrong technically. No student is named.
 */
class PilotReport
{
    public function __construct(private readonly Outcomes $outcomes) {}

    /** The last day the report covers: the endline window's end, or today if earlier. */
    public function until(Pilot $pilot): CarbonImmutable
    {
        $end = $pilot->endlineOn()->addDays($pilot->window_days - 1);
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        return $today->lt($end) ? $today : $end;
    }

    private static function pct(?int $score, ?int $max): ?float
    {
        return $max ? round(100 * $score / $max, 1) : null;
    }

    public function build(Pilot $pilot): array
    {
        $from = $pilot->start();
        $until = $this->until($pilot);
        $rows = PilotStudent::query()->with(['baseline:id,status,score,max_score', 'endline:id,status,score,max_score'])->where('pilot_id', $pilot->id)->get();
        $days = StudyDay::query()->whereIn('student_id', $rows->pluck('student_id'))->whereBetween('day', [$from->toDateString(), $until->toDateString().' 23:59:59'])->get()->groupBy('student_id');
        $weeks = max(1, (int) ceil(($from->diffInDays($until) + 1) / 7));

        $people = $rows->map(function (PilotStudent $r) use ($days) {
            $b = $r->baseline?->status === 'submitted' ? self::pct($r->baseline->score, $r->baseline->max_score) : null;
            $e = $r->endline?->status === 'submitted' ? self::pct($r->endline->score, $r->endline->max_score) : null;
            $mine = $days->get($r->student_id, collect());
            $active = $mine->filter(fn (StudyDay $d) => $d->minutes() >= 5);

            return ['id' => $r->student_id, 'group' => $r->group, 'baseline' => $b, 'endline' => $e, 'gain' => $b !== null && $e !== null ? round($e - $b, 1) : null,
                'minutes' => (int) $mine->sum(fn (StudyDay $d) => $d->minutes()), 'last_active' => $active->max('day')];
        });

        $group = fn (string $g) => $people->where('group', $g);
        $summary = fn (Collection $c) => [
            'students' => $c->count(), 'baseline' => $c->whereNotNull('baseline')->count(), 'endline' => $c->whereNotNull('endline')->count(), 'both' => $c->whereNotNull('gain')->count(),
            'baseline_median' => Outcomes::median($c->whereNotNull('baseline')->pluck('baseline')->all()),
            'endline_median' => Outcomes::median($c->whereNotNull('endline')->pluck('endline')->all()),
            'median_gain' => Outcomes::median($c->whereNotNull('gain')->pluck('gain')->all()),
        ];
        $pilotGroup = $summary($group('pilot'));
        $comparison = $summary($group('comparison'));
        $difference = $pilotGroup['median_gain'] !== null && $comparison['median_gain'] !== null ? round($pilotGroup['median_gain'] - $comparison['median_gain'], 1) : null;

        return [
            'pilot' => ['name' => $pilot->name, 'exam' => $pilot->exam?->name, 'demo' => $pilot->demo, 'starts_on' => $from->toDateString(), 'until' => $until->toDateString(),
                'weeks' => $pilot->weeks, 'locked_at' => $pilot->locked_at?->toDateString(), 'status' => $pilot->status],
            'learning' => ['pilot' => $pilotGroup, 'comparison' => $comparison, 'difference' => $difference],
            'dose' => $this->dose($group('pilot')->whereNotNull('gain')->values(), $weeks),
            'criteria' => $this->criteria($pilot, $group('pilot'), $days, $from, $until, $weeks, $pilotGroup),
            'stopped' => $this->stopped($group('pilot'), $from, $until),
            'contamination' => $group('comparison')->filter(fn ($p) => $p['minutes'] >= 30)->count(),
            'feedback' => $this->feedback($pilot),
            'problems' => $this->problems($from, $until),
        ];
    }

    /** Gains by thirds of time on task: does more time on MVA go with more learning? */
    private function dose(Collection $withGain, int $weeks): array
    {
        if ($withGain->count() < 6) {
            return ['thirds' => [], 'note' => 'Too few students with both checks to split into thirds.'];
        }
        $sorted = $withGain->sortBy('minutes')->values();
        $size = (int) ceil($sorted->count() / 3);

        return ['thirds' => collect(['Least time', 'Middle', 'Most time'])->map(function ($label, $i) use ($sorted, $size, $weeks) {
            $part = $sorted->slice($i * $size, $size);

            return ['label' => $label, 'students' => $part->count(), 'hours_a_week' => round((Outcomes::median($part->pluck('minutes')->all()) ?? 0) / 60 / $weeks, 1),
                'median_gain' => Outcomes::median($part->pluck('gain')->all())];
        })->all(), 'note' => null];
    }

    private function criteria(Pilot $pilot, Collection $students, Collection $days, CarbonImmutable $from, CarbonImmutable $until, int $weeks, array $learning): array
    {
        $ids = $students->pluck('id')->all();
        $lastWeekFrom = $until->subDays(6);
        $fourPlus = $students->isEmpty() ? null : round(100 * $students->filter(fn ($p) => $days->get($p['id'], collect())
            ->filter(fn (StudyDay $d) => $d->minutes() >= 5 && $d->day->betweenIncluded($lastWeekFrom, $until->endOfDay()))->count() >= 4)->count() / $students->count());
        $hours = Outcomes::median($students->map(fn ($p) => $p['minutes'] / 60 / $weeks)->all());
        $strong = $ids ? $this->outcomes->report(['ids' => $ids], $weeks, $until)['mastery']['reached_pct'] : null;
        $scores = $pilot->feedback()->get()->flatMap(fn ($f) => array_values($f->scores));
        $actual = [
            'four_plus_days' => $fourPlus, 'median_hours' => $hours !== null ? round($hours, 1) : null, 'median_gain' => $learning['median_gain'],
            'chapters_strong' => $strong, 'feedback' => $scores->isNotEmpty() ? round($scores->avg(), 2) : null,
        ];

        return collect($pilot->criteria)->map(fn ($c) => $c + ['actual' => $actual[$c['key']] ?? null,
            'met' => isset($actual[$c['key']]) ? $actual[$c['key']] >= $c['target'] : null])->all();
    }

    /** Pilot students who stopped: no study in the last 14 days of the period, by the week they last studied. */
    private function stopped(Collection $students, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $cut = $until->subDays(13);
        $stopped = $students->filter(fn ($p) => ! $p['last_active'] || $p['last_active']->lt($cut));
        $byWeek = $stopped->groupBy(fn ($p) => $p['last_active'] ? 'Week '.(intdiv((int) $from->diffInDays($p['last_active']), 7) + 1) : 'Never started')
            ->map->count()->sortKeys();

        return ['count' => $stopped->count(), 'of' => $students->count(), 'by_week' => $byWeek->all()];
    }

    private function feedback(Pilot $pilot): array
    {
        $rows = $pilot->feedback()->get();

        return [
            'by_role' => collect(Pilots::QUESTIONS)->map(function ($qs, $role) use ($rows) {
                $mine = $rows->where('role', $role);

                return ['answers' => $mine->count(), 'questions' => collect($qs)->map(fn ($text, $k) => ['text' => $text,
                    'average' => $mine->isNotEmpty() ? round($mine->avg(fn ($f) => $f->scores[$k] ?? 0), 1) : null])->values()->all()];
            })->all(),
            'comments' => $rows->whereNotNull('comment')->sortByDesc('id')->take(20)->map(fn ($f) => ['role' => $f->role, 'text' => $f->comment])->values()->all(),
        ];
    }

    /** Technical problems in the period (for every student, not just the pilot's). */
    private function problems(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $q = Issue::query()->where('last_seen_at', '>=', $from->utc())->where('first_seen_at', '<=', $until->endOfDay()->utc());

        return [
            'by_kind' => (clone $q)->selectRaw('kind, count(*) as problems, sum(count) as times')->groupBy('kind')->get()
                ->mapWithKeys(fn ($r) => [$r->kind => ['problems' => (int) $r->problems, 'times' => (int) $r->times]])->all(),
            'top' => (clone $q)->whereIn('kind', ['error', 'crash', 'sync'])->orderByDesc('count')->limit(5)->get(['kind', 'title', 'count'])->toArray(),
        ];
    }
}
