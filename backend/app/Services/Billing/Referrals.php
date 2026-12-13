<?php

namespace App\Services\Billing;

use App\Models\AppSetting;
use App\Models\Consent;
use App\Models\Partner;
use App\Models\PartnerLedger;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Student;
use App\Services\Costs\UnitEconomics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Referrals (Sprint 8A). A friend who joins with a student's code gets extra free days at once.
 * When the friend first pays and the refund window has passed, the student who invited them gets
 * what HQ chose: free days, cashback, or both. Cashback goes back as a partial refund to whatever
 * paid for the student's own plan (usually a parent's UPI), with a GST credit note; no bank details
 * are ever asked of a student. No leaderboard, no countdowns, a monthly cap.
 *
 * Adult partners (schools, coaching centres, teachers, NGOs) earn a commission on the net revenue
 * (after GST, less refunds) of the students they bring, for a set number of months. HQ cannot set a
 * commission above the highest share that still leaves the target margin.
 */
class Referrals
{
    public const DEFAULTS = [
        'on' => true, 'friend_days' => 7, 'mode' => 'both', 'referrer_days' => 30, 'cashback_inr' => 100,
        'monthly_cap' => 5, 'hold_days' => 15, 'join_window_days' => 30, 'tds_pct' => 2, 'tds_threshold_inr' => 20000,
    ];

    public const MODES = ['days' => 'Free days', 'cashback' => 'Cashback', 'both' => 'Free days and cashback'];

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly Access $access, private readonly Razorpay $razorpay, private readonly Invoices $invoices) {}

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, (array) AppSetting::get('referrals.settings', []));
    }

    /** The highest commission (and cashback, as a share of net revenue) that keeps the target margin. */
    public function maxSharePct(): float
    {
        return (float) app(UnitEconomics::class)->calculate()['max_commission_pct'];
    }

    public function codeFor(Student $student): ReferralCode
    {
        return ReferralCode::query()->where('student_id', $student->id)->first()
            ?? ReferralCode::query()->create(['student_id' => $student->id, 'code' => $this->newCode($student->name)]);
    }

    public function codeForPartner(Partner $partner): ReferralCode
    {
        return $partner->code ?? ReferralCode::query()->create(['partner_id' => $partner->id, 'code' => $this->newCode($partner->name)]);
    }

    public static function normalise(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function looksLikeReferral(string $code): bool
    {
        $c = self::normalise($code);

        return ReferralCode::query()->where('code', $c)->exists();
    }

    /** A friend enters a code: they get their extra days now. */
    public function apply(Student $friend, string $input): array
    {
        $s = self::settings();
        $fail = fn (string $m) => throw ValidationException::withMessages(['code' => $m]);
        if (! $s['on']) {
            $fail('Invite codes are paused right now.');
        }
        $code = ReferralCode::query()->with(['student', 'partner'])->where('code', self::normalise($input))->first() ?? $fail('That code is not right. Check the letters and try again.');
        if ($code->student_id === $friend->id) {
            $fail('That is your own invite code. Share it with a friend instead.');
        }
        if ($code->partner && ! $code->partner->active) {
            $fail('This code is no longer active.');
        }
        if (Referral::query()->where('student_id', $friend->id)->exists()) {
            $fail('You have already used an invite code.');
        }
        if (Payment::query()->where('student_id', $friend->id)->where('status', 'paid')->exists()) {
            $fail('Invite codes are for new students, before their first payment.');
        }
        if ($friend->created_at && $friend->created_at->lt(now()->subDays((int) $s['join_window_days']))) {
            $fail("Invite codes can be used in your first {$s['join_window_days']} days.");
        }
        if ($code->student && $this->sameFamily($code->student, $friend)) {
            $fail('This code cannot be used on this account.');
        }

        return DB::transaction(function () use ($code, $friend, $s) {
            Referral::query()->create(['referral_code_id' => $code->id, 'student_id' => $friend->id, 'status' => 'joined']);
            $days = (int) $s['friend_days'];
            $sub = $days > 0 ? $this->access->extend($friend, 'referral', null, 0, $days) : null;

            return ['days' => $days, 'from' => $code->partner?->name ?? trim(strtok((string) $code->student?->name, ' ') ?: 'a friend'), 'until' => $sub?->ends_at?->toIso8601String()];
        });
    }

    /** Called when any payment is marked paid. */
    public function onPaid(Payment $payment): void
    {
        $referral = Referral::query()->with('code.partner')->where('student_id', $payment->student_id)->whereIn('status', ['joined', 'converted', 'rewarded'])->first();
        if (! $referral) {
            return;
        }
        if ($referral->status === 'joined') {
            $referral->update(['status' => 'converted', 'first_payment_id' => $payment->id, 'converted_at' => now()]);
        }
        $partner = $referral->code->partner;
        if ($partner && $referral->converted_at && $payment->paid_at && $payment->paid_at->lte($referral->converted_at->copy()->addMonthsNoOverflow($partner->commission_months))) {
            $net = (int) round($payment->amount_paise * 100 / (100 + (int) config('billing.gst_pct')));
            PartnerLedger::query()->firstOrCreate(['partner_id' => $partner->id, 'kind' => 'earning', 'payment_id' => $payment->id], [
                'amount_paise' => (int) round($net * $partner->commission_pct / 100),
                'available_at' => $payment->paid_at->copy()->addDays((int) self::settings()['hold_days']),
                'note' => $partner->commission_pct.'% of '.number_format($net / 100, 2).' net',
            ]);
        }
    }

    /** Called when a payment is refunded (fully or in part, except MVA's own cashback refunds). */
    public function onRefund(Payment $payment): void
    {
        $referral = Referral::query()->where('first_payment_id', $payment->id)->where('status', 'converted')->first();
        if ($referral && $payment->refunded_paise >= $payment->amount_paise) {
            $referral->update(['status' => 'void', 'void_reason' => 'refunded']);
        }
        $earning = PartnerLedger::query()->where('kind', 'earning')->where('payment_id', $payment->id)->first();
        if ($earning) {
            $share = (int) round($earning->amount_paise * min(1, $payment->refunded_paise / max(1, $payment->amount_paise)));
            PartnerLedger::query()->updateOrCreate(['partner_id' => $earning->partner_id, 'kind' => 'reversal', 'payment_id' => $payment->id],
                ['amount_paise' => -$share, 'available_at' => now(), 'note' => 'Refund']);
        }
    }

    /** Gives the rewards that are due (after the refund window, within the monthly cap). Returns how many referrals moved on. */
    public function settle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $s = self::settings();
        $moved = 0;
        $due = Referral::query()->with(['code.student', 'firstPayment'])->where('status', 'converted')->whereNotNull('converted_at')
            ->where('converted_at', '<=', $now->subDays((int) $s['hold_days'])->utc())->whereHas('code', fn ($q) => $q->whereNotNull('student_id'))->oldest('converted_at')->get();
        foreach ($due as $r) {
            $referrer = $r->code->student;
            $first = $r->firstPayment;
            if (! $referrer || ! $first || $first->refunded_paise >= $first->amount_paise) {
                $r->update(['status' => 'void', 'void_reason' => $first ? 'refunded' : 'no_payment']);

                continue;
            }
            $reward = (array) $r->reward;
            $alreadyThisMonth = Referral::query()->whereHas('code', fn ($q) => $q->where('student_id', $referrer->id))->where('id', '!=', $r->id)
                ->whereNotNull('rewarded_at')->where('rewarded_at', '>=', $now->startOfMonth()->utc())->count();
            if (! isset($reward['started']) && $alreadyThisMonth >= (int) $s['monthly_cap']) {
                continue; // waits for next month: never lost
            }
            $reward['started'] = true;
            $reward['mode'] ??= $s['mode'];
            if (in_array($reward['mode'], ['days', 'both'], true) && ! isset($reward['days'])) {
                $this->access->extend($referrer, 'referral', null, 0, (int) $s['referrer_days']);
                $reward['days'] = (int) $s['referrer_days'];
            }
            if (in_array($reward['mode'], ['cashback', 'both'], true) && ! isset($reward['cashback_paise'])) {
                $net = (int) round($first->amount_paise * 100 / (100 + (int) config('billing.gst_pct')));
                $amount = (int) min((int) $s['cashback_inr'] * 100, floor($net * $this->maxSharePct() / 100));
                $paid = $amount > 0 ? $this->cashback($referrer, $r, $amount) : null;
                if ($paid) {
                    $reward += $paid;
                } else {
                    $reward['cashback_waiting'] = $amount; // until the student has a payment it can go back to
                }
            }
            $done = ! in_array($reward['mode'], ['cashback', 'both'], true) || isset($reward['cashback_paise']);
            if ($done) {
                unset($reward['cashback_waiting']);
            }
            $r->update(['reward' => $reward] + ($done ? ['status' => 'rewarded', 'rewarded_at' => now()] : []) + (! $r->rewarded_at && isset($reward['days']) ? ['rewarded_at' => now()] : []));
            $moved++;
        }

        return $moved;
    }

    /** A partial refund on the student's own latest payment that has room for it, with a credit note. */
    private function cashback(Student $referrer, Referral $r, int $amount): ?array
    {
        $payment = Payment::query()->where('student_id', $referrer->id)->where('status', 'paid')->whereNotNull('razorpay_payment_id')
            ->where('paid_at', '>=', now()->subDays(170))->latest('paid_at')->get()
            ->first(fn (Payment $p) => $p->amount_paise - $p->refunded_paise - 100 >= $amount); // keep at least ₹1 so the payment stays a sale
        if (! $payment || ! $this->razorpay->connected()) {
            return null;
        }
        try {
            $refund = $this->razorpay->refund($payment->razorpay_payment_id, $amount, ['reason' => 'referral', 'referral_id' => (string) $r->id]);
        } catch (Throwable $e) {
            Log::warning('Referral cashback failed', ['referral' => $r->id, 'error' => $e->getMessage()]);

            return null;
        }
        $payment->increment('refunded_paise', $amount);
        $note = $this->invoices->issue($payment->fresh(), 'credit_note', $amount, 'referral:'.$r->id);

        return ['cashback_paise' => $amount, 'payment_id' => $payment->id, 'refund_id' => $refund['id'] ?? null, 'credit_note' => $note->number];
    }

    /** What the student sees on their invite card. */
    public function summary(Student $student): array
    {
        $s = self::settings();
        $code = $this->codeFor($student);
        $mine = Referral::query()->where('referral_code_id', $code->id)->get();

        return [
            'on' => (bool) $s['on'], 'code' => $code->code, 'friend_days' => (int) $s['friend_days'], 'mode' => $s['mode'],
            'referrer_days' => (int) $s['referrer_days'], 'cashback_inr' => (int) $s['cashback_inr'], 'hold_days' => (int) $s['hold_days'],
            'joined' => $mine->count(), 'paid' => $mine->whereIn('status', ['converted', 'rewarded'])->count(),
            'days_earned' => (int) $mine->sum(fn ($r) => $r->reward['days'] ?? 0),
            'cashback_earned' => (int) round($mine->sum(fn ($r) => $r->reward['cashback_paise'] ?? 0) / 100),
            'cashback_waiting' => (int) round($mine->sum(fn ($r) => $r->reward['cashback_waiting'] ?? 0) / 100),
            'used_code' => Referral::query()->where('student_id', $student->id)->exists(),
        ];
    }

    /** Partner money: earnings that passed the refund window, less reversals, payouts and TDS. */
    public function balance(Partner $partner): array
    {
        $rows = PartnerLedger::query()->where('partner_id', $partner->id)->get();
        $available = (int) $rows->filter(fn ($l) => $l->kind !== 'earning' || ($l->available_at && $l->available_at->isPast()))->sum('amount_paise');
        $pending = (int) $rows->where('kind', 'earning')->filter(fn ($l) => $l->available_at && $l->available_at->isFuture())->sum('amount_paise');

        return ['available' => $available, 'pending' => $pending, 'earned' => (int) $rows->where('kind', 'earning')->sum('amount_paise'), 'paid' => -(int) $rows->whereIn('kind', ['payout', 'tds'])->sum('amount_paise')];
    }

    /**
     * Records a payout HQ made by bank transfer or UPI. TDS (section 194H, commission) is held back once
     * the partner's commission this financial year passes the threshold. Rates are HQ settings: confirm with the accountant.
     */
    public function payout(Partner $partner, int $amountPaise, string $reference, ?int $by): array
    {
        $s = self::settings();
        $balance = $this->balance($partner)['available'];
        if ($amountPaise <= 0 || $amountPaise > $balance) {
            throw ValidationException::withMessages(['amount' => 'The payout must be more than ₹0 and at most the available ₹'.number_format($balance / 100, 2).'.']);
        }
        $fyStart = CarbonImmutable::now('Asia/Kolkata')->month >= 4 ? CarbonImmutable::now('Asia/Kolkata')->startOfYear()->addMonths(3) : CarbonImmutable::now('Asia/Kolkata')->subYear()->startOfYear()->addMonths(3);
        $yearSoFar = -(int) PartnerLedger::query()->where('partner_id', $partner->id)->whereIn('kind', ['payout', 'tds'])->where('created_at', '>=', $fyStart->utc())->sum('amount_paise');
        $tds = ($yearSoFar + $amountPaise) > (int) $s['tds_threshold_inr'] * 100 ? (int) round($amountPaise * (float) $s['tds_pct'] / 100) : 0;

        return DB::transaction(function () use ($partner, $amountPaise, $tds, $reference, $by) {
            PartnerLedger::query()->create(['partner_id' => $partner->id, 'kind' => 'payout', 'amount_paise' => -($amountPaise - $tds), 'reference' => $reference, 'created_by' => $by, 'note' => 'Paid']);
            if ($tds > 0) {
                PartnerLedger::query()->create(['partner_id' => $partner->id, 'kind' => 'tds', 'amount_paise' => -$tds, 'reference' => $reference, 'created_by' => $by, 'note' => 'TDS u/s 194H']);
            }

            return ['paid' => $amountPaise - $tds, 'tds' => $tds];
        });
    }

    /** Same parent number or same phone: a family cannot refer itself. */
    private function sameFamily(Student $a, Student $b): bool
    {
        if ($a->phone === $b->phone) {
            return true;
        }
        $pa = Consent::query()->where('student_id', $a->id)->where('given_by', 'parent')->whereNotNull('parent_phone')->pluck('parent_phone');
        $pb = Consent::query()->where('student_id', $b->id)->where('given_by', 'parent')->whereNotNull('parent_phone')->pluck('parent_phone');

        return $pa->intersect($pb)->isNotEmpty() || $pa->contains($b->phone) || $pb->contains($a->phone);
    }

    private function newCode(?string $name): string
    {
        $prefix = substr(strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $name) ?: 'MVA'), 0, 4);
        do {
            $code = $prefix;
            for ($i = 0; $i < 4; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (ReferralCode::query()->where('code', $code)->exists());

        return $code;
    }
}
