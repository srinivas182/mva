<?php

namespace App\Services\Learning;

use App\Models\Student;
use App\Models\StudyDay;
use Carbon\CarbonImmutable;

/**
 * Sprint 17D: a gentle daily habit.
 *
 * - The student chooses a daily goal (questions a day; default from the minutes they chose).
 * - A day keeps the streak when the goal is met, or when the student studied at least 20 minutes.
 * - One missed day in any seven is forgiven automatically, so a bad day or no signal never breaks it.
 * - Today never breaks the streak until it is over. No shame, ever: a broken streak restarts kindly.
 */
class Habit
{
    public const GOALS = [10, 15, 20, 30, 40, 50];

    public function goal(Student $student): int
    {
        $student->loadMissing('profile');
        $chosen = $student->profile?->daily_goal;

        return $chosen ?: max(10, min(50, (int) round(($student->profile?->daily_minutes ?? 60) / 3 / 5) * 5));
    }

    /** Sprint 18D: the days in [from, to] on which the daily goal was kept (date strings). */
    public function keptDays(Student $student, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $goal = $this->goal($student);

        return StudyDay::query()->where('student_id', $student->id)
            ->whereDate('day', '>=', $from->toDateString())->whereDate('day', '<=', $to->toDateString())->get()
            ->filter(fn ($r) => $r->answers >= $goal || ($r->lesson_seconds + $r->practice_seconds + $r->test_seconds) >= 1200)
            ->map(fn ($r) => CarbonImmutable::parse($r->day)->toDateString())->values()->all();
    }

    public function summary(Student $student, ?CarbonImmutable $today = null): array
    {
        $today ??= Planner::today();
        $goal = $this->goal($student);
        $days = StudyDay::query()->where('student_id', $student->id)->whereDate('day', '>=', $today->subDays(120)->toDateString())->get()
            ->keyBy(fn ($d) => CarbonImmutable::parse($d->day)->toDateString());
        $kept = fn (CarbonImmutable $d) => ($r = $days[$d->toDateString()] ?? null) !== null
            && ($r->answers >= $goal || ($r->lesson_seconds + $r->practice_seconds + $r->test_seconds) >= 1200);

        // Walk back from yesterday; one forgiven day per seven.
        $streak = $kept($today) ? 1 : 0;
        $forgiven = [];
        $day = $today->subDay();
        for ($i = 0; $i < 120; $i++, $day = $day->subDay()) {
            if ($kept($day)) {
                $streak++;

                continue;
            }
            $recent = array_filter($forgiven, fn ($f) => $f->diffInDays($day, true) < 7);
            if (! $recent && $streak > 0) {
                $forgiven[] = $day;

                continue;
            }
            break;
        }
        $usedThisWeek = collect($forgiven)->contains(fn ($f) => $f->diffInDays($today, true) < 7);
        $todayRow = $days[$today->toDateString()] ?? null;

        return [
            'goal' => $goal,
            'goals' => self::GOALS,
            'today' => (int) ($todayRow?->answers ?? 0),
            'done_today' => $kept($today),
            'streak' => $streak,
            'forgiven' => count($forgiven),
            'spare_day' => ! $usedThisWeek, // a missed day this week would still be forgiven
            'week' => collect(range(6, 0))->map(fn ($n) => ['day' => $today->subDays($n)->toDateString(), 'kept' => $kept($today->subDays($n))])->all(),
        ];
    }
}
