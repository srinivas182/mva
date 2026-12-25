<?php

namespace App\Services\Billing;

use App\Models\Student;
use App\Models\Subscription;
use Carbon\CarbonInterface;

/**
 * Who can study (Sprint 7C). Every student gets one free trial (7 days by default, no payment
 * details). After it, lessons, practice, tests and Ask need a paid plan or a code — but only
 * once HQ has connected Razorpay and added the GSTIN, so nobody is locked out before they can pay.
 */
class Access
{
    public function __construct(private readonly Razorpay $razorpay) {}

    /** Payments can be taken: Razorpay connected and a GSTIN for invoices. */
    public function paymentsOpen(): bool
    {
        return $this->razorpay->connected() && Billing::gstinReady();
    }

    public function enforced(): bool
    {
        return $this->paymentsOpen() && Billing::settings()['enforce'];
    }

    /** The student's free trial, started the first time it is needed. */
    public function trial(Student $student): Subscription
    {
        $days = Billing::settings()['trial_days'];
        $from = $student->profile?->onboarded_at ?? $student->created_at ?? now();

        return Subscription::query()->firstOrCreate(
            ['student_id' => $student->id, 'source' => 'trial'],
            ['status' => 'active', 'starts_at' => $from, 'ends_at' => $from->copy()->addDays($days)],
        );
    }

    /** When access runs out (the latest end of any trial, paid plan or code still counting). */
    public function until(Student $student): ?CarbonInterface
    {
        $this->trial($student);
        $grace = (int) config('billing.grace_days');

        return Subscription::query()->where('student_id', $student->id)->whereIn('status', ['active', 'past_due', 'cancelled'])
            ->get()->map(fn (Subscription $s) => $s->status === 'past_due' ? $s->ends_at?->copy()->addDays($grace) : $s->ends_at)
            ->filter()->max();
    }

    public function allowed(Student $student): bool
    {
        if (! $this->enforced() || $student->expert_reviewer) { // Sprint 17A: expert learners check every chapter
            return true;
        }
        $until = $this->until($student);

        return $until !== null && $until->isFuture();
    }

    /** What the app shows on Me and the plans screen. */
    public function status(Student $student): array
    {
        $until = $this->until($student);
        $current = Subscription::query()->with('package')->where('student_id', $student->id)->whereIn('status', ['active', 'past_due', 'cancelled'])
            ->where('ends_at', '>', now())->orderByRaw("case source when 'payment' then 0 when 'code' then 1 when 'referral' then 2 else 3 end")->latest('ends_at')->first();
        $renewing = Subscription::query()->where('student_id', $student->id)->where('renews', true)->whereIn('status', ['active', 'past_due'])->latest('id')->first();
        $daysLeft = $until ? (int) max(0, ceil(now()->diffInHours($until, false) / 24)) : 0;
        $state = match (true) {
            ! $this->enforced() && ! $current => 'open',
            $until === null || $until->isPast() => 'ended',
            $renewing?->status === 'past_due' => 'past_due',
            $current?->source === 'trial' => 'trial',
            default => 'active',
        };

        return [
            'state' => $state, 'until' => $until?->toIso8601String(), 'days_left' => $daysLeft,
            'source' => $current?->source, 'package' => $current?->package?->name,
            'renews' => (bool) $renewing && $renewing->status === 'active', 'renewing_id' => $renewing?->id,
            'payments_open' => $this->paymentsOpen(), 'trial_days' => Billing::settings()['trial_days'],
        ];
    }

    /** Adds a period after whatever access the student already has, so no paid day is lost. */
    public function extend(Student $student, string $source, ?int $packageId, int $months = 0, int $days = 0, ?Subscription $into = null): Subscription
    {
        $until = $this->until($student);
        $start = $until && $until->isFuture() ? $until->copy() : now();
        $end = $start->copy()->addMonthsNoOverflow($months)->addDays($days);
        if ($into) {
            $into->update(['status' => 'active', 'starts_at' => $into->starts_at ?? $start, 'ends_at' => $end]);

            return $into;
        }

        return Subscription::query()->create([
            'student_id' => $student->id, 'package_id' => $packageId, 'source' => $source, 'status' => 'active', 'starts_at' => $start, 'ends_at' => $end,
        ]);
    }
}
