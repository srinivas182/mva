<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SeatOrder;
use App\Models\Subscription;
use App\Services\Partners\Seats;
use Illuminate\Support\Facades\DB;

/**
 * Razorpay's webhook (Sprint 7C): the source of truth for renewals, failed payments, cancelled
 * mandates and refunds. Every event is safe to receive twice.
 */
class Webhooks
{
    public function __construct(private readonly Checkout $checkout, private readonly Invoices $invoices) {}

    public function handle(array $event): string
    {
        $type = (string) ($event['event'] ?? '');
        $pay = $event['payload']['payment']['entity'] ?? null;
        $sub = $event['payload']['subscription']['entity'] ?? null;

        return match ($type) {
            'payment.captured' => $this->captured($pay),
            'payment.failed' => $this->failed($pay),
            'subscription.charged' => $this->charged($sub, $pay),
            'subscription.activated' => $this->subscriptionStatus($sub, 'active'),
            'subscription.halted', 'subscription.pending' => $this->subscriptionStatus($sub, 'past_due'),
            'subscription.cancelled', 'subscription.completed' => $this->cancelled($sub),
            'payment_link.paid' => $this->seatLinkPaid($event['payload']['payment_link']['entity'] ?? null, $pay),
            'refund.processed' => $this->refunded($event['payload']['refund']['entity'] ?? null),
            default => 'ignored',
        };
    }

    /** Sprint 9C: a partner paid a seat order through its Razorpay payment link. */
    private function seatLinkPaid(?array $link, ?array $pay): string
    {
        $order = $link ? SeatOrder::query()->where('razorpay_link_id', $link['id'] ?? '')->first() : null;
        if (! $order) {
            return 'unknown';
        }
        if ((int) ($link['amount_paid'] ?? $pay['amount'] ?? 0) < $order->amount_paise) {
            return 'short';
        }
        app(Seats::class)->markPaid($order, null, $pay['id'] ?? null);

        return 'seats_paid';
    }

    /** One-time payments: matched to the order MVA created. */
    private function captured(?array $p): string
    {
        if (! $p || empty($p['order_id'])) {
            return 'ignored';
        }
        $payment = Payment::query()->where('razorpay_order_id', $p['order_id'])->first();
        if (! $payment) {
            return 'unknown';
        }
        $this->checkout->markPaid($payment, $p['id'], $p['method'] ?? null);

        return 'paid';
    }

    private function failed(?array $p): string
    {
        $payment = $p && ! empty($p['order_id']) ? Payment::query()->where('razorpay_order_id', $p['order_id'])->where('status', 'created')->first() : null;
        $payment?->update(['status' => 'failed', 'method' => $p['method'] ?? null]);

        return $payment ? 'failed' : 'ignored';
    }

    /** Each monthly charge, the first one included: one payment per Razorpay payment id. */
    private function charged(?array $s, ?array $p): string
    {
        $local = $s ? Subscription::query()->with('package', 'student')->where('razorpay_subscription_id', $s['id'] ?? '')->first() : null;
        if (! $local || ! $p) {
            return 'unknown';
        }
        if (Payment::query()->where('razorpay_payment_id', $p['id'])->exists()) {
            return 'duplicate';
        }
        // The first charge may already have a waiting checkout payment; renewals get a new one.
        $payment = Payment::query()->where('subscription_id', $local->id)->where('status', 'created')->oldest('id')->first()
            ?? Payment::query()->create([
                'student_id' => $local->student_id, 'package_id' => $local->package_id, 'subscription_id' => $local->id,
                'amount_paise' => (int) ($p['amount'] ?? ($local->package?->price_inr ?? 0) * 100), 'status' => 'created',
                'state' => $local->student->profile?->state,
            ]);
        $this->checkout->markPaid($payment, $p['id'], $p['method'] ?? null);

        return 'paid';
    }

    private function subscriptionStatus(?array $s, string $status): string
    {
        $local = $s ? Subscription::query()->where('razorpay_subscription_id', $s['id'] ?? '')->first() : null;
        if (! $local || in_array($local->status, ['cancelled', 'ended'], true) || ($status === 'active' && $local->status === 'pending')) {
            return 'ignored'; // "pending" turns active only when money arrives
        }
        $local->update(['status' => $status]);

        return $status;
    }

    /** A cancelled mandate keeps the time already paid for; it just stops renewing. */
    private function cancelled(?array $s): string
    {
        $local = $s ? Subscription::query()->where('razorpay_subscription_id', $s['id'] ?? '')->first() : null;
        if (! $local) {
            return 'unknown';
        }
        $local->update(['renews' => false, 'status' => $local->ends_at ? 'cancelled' : 'ended', 'cancelled_at' => $local->cancelled_at ?? now()]);

        return 'cancelled';
    }

    private function refunded(?array $r): string
    {
        $payment = $r ? Payment::query()->where('razorpay_payment_id', $r['payment_id'] ?? '')->first() : null;
        if (! $payment) {
            return 'unknown';
        }
        if (($r['notes']['reason'] ?? null) === 'referral') {
            return 'ignored'; // MVA's own referral cashback, already recorded with its credit note
        }
        $amount = (int) ($r['amount'] ?? $payment->amount_paise);
        if ($amount < $payment->amount_paise - $payment->refunded_paise) {
            $this->recordPartialRefund($payment, $amount, (string) ($r['id'] ?? ''));

            return 'partial';
        }
        $this->recordRefund($payment);

        return 'refunded';
    }

    /** A refund of part of a payment made in Razorpay's dashboard: a credit note for that amount, access unchanged. */
    public function recordPartialRefund(Payment $payment, int $amount, string $refundId): void
    {
        DB::transaction(function () use ($payment, $amount, $refundId) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if (Invoice::query()->where('payment_id', $payment->id)->where('reference', 'refund:'.$refundId)->exists()) {
                return;
            }
            $payment->increment('refunded_paise', $amount);
            $this->invoices->issue($payment->fresh(), 'credit_note', $amount, 'refund:'.$refundId);
            app(Referrals::class)->onRefund($payment->fresh());
        });
    }

    /** Marks a refund, ends the access it bought (from now) and issues a credit note. */
    public function recordRefund(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'refunded') {
                return;
            }
            $before = (int) $payment->refunded_paise; // a cashback may already have gone back
            $payment->update(['status' => 'refunded', 'refunded_at' => now(), 'refunded_paise' => $payment->amount_paise]);
            $months = $payment->package?->billing === 'monthly' ? 1 : (int) ($payment->package?->months ?? 1);
            $sub = $payment->subscription ?? Subscription::query()->where('student_id', $payment->student_id)->where('source', 'payment')
                ->where('package_id', $payment->package_id)->where('status', 'active')->latest('id')->first();
            if ($sub && $sub->ends_at) {
                $ends = $sub->ends_at->copy()->subMonthsNoOverflow($months);
                $sub->update(['ends_at' => $ends->isPast() ? now() : $ends]);
            }
            $this->invoices->issue($payment, 'credit_note', $payment->amount_paise - $before);
            app(Referrals::class)->onRefund($payment->fresh());
        });
    }
}
