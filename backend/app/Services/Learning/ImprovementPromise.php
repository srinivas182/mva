<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\PromiseClaim;
use App\Models\Student;
use App\Services\Billing\Access;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 18D: the improvement promise (agreed 25 Dec 2026). A student who follows the plan at least
 * 5 days a week for 6 weeks and whose readiness does not rise gets a free month and a mentor review
 * of their plan. Weeks are counted back from yesterday in 7-day blocks; the readiness compared is the
 * same exam's score today and at the start of those weeks. One claim per 90 days.
 */
class ImprovementPromise
{
    public function __construct(private readonly Habit $habit, private readonly Skills $skills, private readonly Tests $tests, private readonly Access $access) {}

    public function rules(): array
    {
        return array_merge(['days_per_week' => 5, 'weeks' => 6, 'free_months' => 1, 'cooldown_days' => 90], (array) AppSetting::get('promise.rules', []));
    }

    /** Consecutive recent weeks (7-day blocks ending yesterday) with at least the agreed number of kept days. */
    public function weeksOnPlan(Student $student, ?CarbonImmutable $today = null): array
    {
        $r = $this->rules();
        $today ??= Planner::today();
        $end = $today->subDay();
        $kept = array_flip($this->habit->keptDays($student, $end->subDays(7 * $r['weeks'] - 1), $end));
        $weeks = [];
        for ($w = 0; $w < $r['weeks']; $w++) {
            $to = $end->subDays(7 * $w);
            $n = collect(range(0, 6))->filter(fn ($d) => isset($kept[$to->subDays($d)->toDateString()]))->count();
            $weeks[] = $n;
        }
        $streak = 0;
        foreach ($weeks as $n) {
            if ($n < $r['days_per_week']) {
                break;
            }
            $streak++;
        }
        // This week so far (today included) for the progress line.
        $thisWeek = count($this->habit->keptDays($student, $today->subDays(6), $today));

        return ['streak' => $streak, 'weeks' => array_reverse($weeks), 'this_week' => $thisWeek];
    }

    public function status(Student $student, ?CarbonImmutable $today = null): array
    {
        $r = $this->rules();
        $plan = $this->weeksOnPlan($student, $today);
        $last = PromiseClaim::query()->where('student_id', $student->id)->latest('id')->first();
        $cooling = $last && $last->created_at->gt(now()->subDays((int) $r['cooldown_days']));
        $base = [
            'weeks_needed' => (int) $r['weeks'], 'days_per_week' => (int) $r['days_per_week'], 'weeks_on_plan' => $plan['streak'],
            'this_week' => $plan['this_week'], 'eligible' => false, 'claim' => $last ? $last->only(['id', 'review_status', 'created_at']) : null,
        ];
        if ($cooling || $plan['streak'] < $r['weeks']) {
            return $base;
        }
        $flat = $this->flatExam($student);

        return array_merge($base, ['eligible' => $flat !== null], $flat ? ['readiness_before' => $flat['before'], 'readiness_now' => $flat['now']] : []);
    }

    /** The first exam on the student's path whose readiness did not rise over the promise window. */
    private function flatExam(Student $student): ?array
    {
        $days = 7 * (int) $this->rules()['weeks'];
        foreach ($this->tests->exams($student) as $exam) {
            $now = $this->skills->forExam($student, $exam)['readiness'];
            $before = $this->skills->forExam($student, $exam, now()->subDays($days))['readiness'];
            if ($now <= $before) {
                return ['exam' => $exam, 'before' => (int) $before, 'now' => (int) $now];
            }
        }

        return null;
    }

    public function claim(Student $student): ?PromiseClaim
    {
        $status = $this->status($student);
        if (! $status['eligible']) {
            return null;
        }
        $flat = $this->flatExam($student);

        return DB::transaction(function () use ($student, $status, $flat) {
            $sub = $this->access->extend($student, 'promise', null, (int) $this->rules()['free_months']);
            $claim = PromiseClaim::create([
                'student_id' => $student->id, 'exam_id' => $flat['exam']->id, 'readiness_before' => $flat['before'], 'readiness_now' => $flat['now'],
                'weeks_on_plan' => $status['weeks_on_plan'], 'subscription_id' => $sub->id, 'review_status' => 'pending',
            ]);
            AuditLog::record('promise.claimed', $claim, ['months' => (int) $this->rules()['free_months']]);

            return $claim;
        });
    }
}
