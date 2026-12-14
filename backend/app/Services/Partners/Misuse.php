<?php

namespace App\Services\Partners;

use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\MisuseAlert;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Seat;
use App\Models\Student;
use App\Models\StudentDevice;
use App\Models\User;
use App\Services\Billing\Referrals;
use Illuminate\Support\Collection;

/**
 * Sprint 9E: daily misuse checks on partners and their codes. Each finding becomes one alert with
 * its evidence for HQ (HQ → Misuse alerts). Only the clear cases (a partner using its own code, one
 * payout account on two partners) hold the partner's earnings automatically; everything else waits
 * for HQ. Alerts pause money or codes, never students: a student keeps learning whatever happens.
 */
class Misuse
{
    public const RULES = [
        'self_referral' => ['high', 'A partner\'s own number used its code'],
        'shared_payout_account' => ['high', 'One payout account on two partners'],
        'shared_devices' => ['medium', 'Several students joined from one phone'],
        'high_refunds' => ['medium', 'Many refunds among a partner\'s students'],
        'code_spike' => ['medium', 'Sudden jump in code use'],
        'stop_after_window' => ['medium', 'Students stop right after the refund window'],
        'unused_seats' => ['low', 'Seats given to numbers that never signed in'],
    ];

    /** Clear cases that hold earnings without waiting for HQ. */
    public const AUTO_HOLD = ['self_referral', 'shared_payout_account'];

    public function __construct(private readonly Payouts $payouts) {}

    /** @return int new alerts */
    public function check(): int
    {
        $new = 0;
        $partners = Partner::query()->with('code')->get();
        foreach ($partners as $p) {
            $ids = $this->referred($p);
            $new += $this->selfReferral($p, $ids) + $this->sharedDevices($p, $ids) + $this->highRefunds($p, $ids)
                + $this->codeSpike($p) + $this->stopAfterWindow($p, $ids) + $this->unusedSeats($p);
        }

        return $new + $this->sharedPayoutAccounts($partners);
    }

    /** @return Collection<int, int> students who joined with the partner's code */
    private function referred(Partner $p): Collection
    {
        return Referral::query()->whereHas('code', fn ($q) => $q->where('partner_id', $p->id))->pluck('student_id');
    }

    private function selfReferral(Partner $p, Collection $ids): int
    {
        if (! $p->phone || $ids->isEmpty()) {
            return 0;
        }
        $own = Student::query()->whereIn('id', $ids)->where('phone', $p->phone)->pluck('id')
            ->merge(Consent::query()->whereIn('student_id', $ids)->where('parent_phone', $p->phone)->pluck('student_id'))->unique()->values();

        return $own->isEmpty() ? 0 : $this->raise('self_referral', $p, 'self:'.$p->id.':'.$own->sort()->implode(','),
            "{$own->count()} ".($own->count() === 1 ? 'student' : 'students')." with the partner's own phone number (as student or parent) joined with its code.",
            ['students' => $own->all(), 'partner_phone' => '••••'.substr($p->phone, -4)]);
    }

    private function sharedPayoutAccounts(Collection $partners): int
    {
        $by = [];
        foreach ($partners as $p) {
            $pay = (array) $p->payout;
            $key = ! empty($pay['upi']) ? 'upi:'.strtolower($pay['upi']) : (! empty($pay['bank_account']) ? 'bank:'.$pay['bank_account'].':'.strtoupper((string) ($pay['ifsc'] ?? '')) : null);
            if ($key) {
                $by[$key][] = $p;
            }
        }
        $new = 0;
        foreach ($by as $key => $group) {
            if (count($group) < 2) {
                continue;
            }
            $names = collect($group)->pluck('name')->join(', ', ' and ');
            foreach ($group as $p) {
                $new += $this->raise('shared_payout_account', $p, 'payacct:'.md5($key).':'.$p->id, "The same payout account is on {$names}.",
                    ['partners' => collect($group)->pluck('id')->all(), 'account' => str_starts_with($key, 'upi:') ? 'UPI ID' : 'bank account ••••'.substr(explode(':', $key)[1], -4)]);
            }
        }

        return $new;
    }

    private function sharedDevices(Partner $p, Collection $ids): int
    {
        if ($ids->count() < 3) {
            return 0;
        }
        $groups = StudentDevice::query()->whereIn('student_id', $ids)->get(['student_id', 'device_uid'])->groupBy('device_uid')
            ->map(fn ($g) => $g->pluck('student_id')->unique()->values())->filter(fn ($s) => $s->count() >= 3);
        $new = 0;
        foreach ($groups as $uid => $students) {
            $new += $this->raise('shared_devices', $p, 'dev:'.$p->id.':'.md5((string) $uid), "{$students->count()} students who joined with this partner's code signed up on the same phone.",
                ['students' => $students->all()]);
        }

        return $new;
    }

    private function highRefunds(Partner $p, Collection $ids): int
    {
        $paid = Payment::query()->whereIn('student_id', $ids)->whereIn('status', ['paid', 'refunded'])->where('created_at', '>=', now()->subDays(90))->get();
        $refunded = $paid->where('status', 'refunded');
        if ($paid->count() < 5 || $refunded->count() / $paid->count() < 0.3) {
            return 0;
        }

        return $this->raise('high_refunds', $p, 'refunds:'.$p->id.':'.now()->format('Y-m'), "{$refunded->count()} of {$paid->count()} payments by this partner's students in 90 days were refunded.",
            ['payments' => $paid->count(), 'refunded' => $refunded->count()]);
    }

    private function codeSpike(Partner $p): int
    {
        $code = $p->code;
        if (! $code) {
            return 0;
        }
        $today = Referral::query()->where('referral_code_id', $code->id)->where('created_at', '>=', now()->subDay())->count();
        $before = Referral::query()->where('referral_code_id', $code->id)->whereBetween('created_at', [now()->subDays(31), now()->subDay()])->count() / 30;
        if ($today < max(20, 5 * $before)) {
            return 0;
        }

        return $this->raise('code_spike', $p, 'spike:'.$p->id.':'.now()->format('Y-m-d'), "{$today} students used the code in the last 24 hours (about ".round($before, 1).' a day before). It may have been posted on a coupon site.',
            ['last_24h' => $today, 'daily_before' => round($before, 1), 'code' => $code->code]);
    }

    private function stopAfterWindow(Partner $p, Collection $ids): int
    {
        $hold = (int) Referrals::settings()['hold_days'];
        $refs = Referral::query()->whereIn('student_id', $ids)->whereIn('status', ['converted', 'rewarded'])->with('student')->get()
            ->filter(fn ($r) => $r->converted_at && $r->converted_at->lt(now()->subDays($hold + 14)));
        if ($refs->count() < 5) {
            return 0;
        }
        $stopped = $refs->filter(fn ($r) => ! $r->student?->last_seen_at || $r->student->last_seen_at->lt($r->converted_at->copy()->addDays($hold + 3)));
        if ($stopped->count() / $refs->count() < 0.5) {
            return 0;
        }

        return $this->raise('stop_after_window', $p, 'stop:'.$p->id.':'.now()->format('Y-m'), "{$stopped->count()} of {$refs->count()} paying students stopped using the app within days of the refund window closing.",
            ['students' => $stopped->pluck('student_id')->values()->all()]);
    }

    private function unusedSeats(Partner $p): int
    {
        $old = Seat::query()->where('partner_id', $p->id)->where('status', 'assigned')->where('assigned_at', '<', now()->subDays(30))->get();
        if ($old->count() < 10) {
            return 0;
        }
        $neverSigned = $old->filter(fn (Seat $s) => ! Student::query()->where('phone', $s->phone)->exists());
        if ($neverSigned->count() < 10) {
            return 0;
        }

        return $this->raise('unused_seats', $p, 'seats:'.$p->id.':'.now()->format('Y-m'), "{$neverSigned->count()} seats were given more than 30 days ago to numbers that never signed in. They can be taken back and given again.",
            ['seats' => $neverSigned->pluck('id')->all()]);
    }

    private function raise(string $rule, Partner $p, string $fingerprint, string $summary, array $evidence): int
    {
        if (MisuseAlert::query()->where('fingerprint', $fingerprint)->exists()) {
            return 0;
        }
        $auto = in_array($rule, self::AUTO_HOLD, true) && ! $p->payouts_held_at;
        MisuseAlert::query()->create(['rule' => $rule, 'severity' => self::RULES[$rule][0], 'partner_id' => $p->id, 'fingerprint' => $fingerprint,
            'summary' => $summary, 'evidence' => $evidence, 'auto_held' => $auto]);
        if ($auto) {
            $this->payouts->holdPartner($p, self::RULES[$rule][1].' (automatic, being checked)', null);
        }

        return 1;
    }

    // ---- HQ actions -------------------------------------------------------------------------

    public function act(MisuseAlert $alert, string $action, ?string $note, User $by): void
    {
        abort_unless($alert->status === 'open', 409);
        $p = $alert->partner;
        match ($action) {
            'hold' => $this->payouts->holdPartner($p, self::RULES[$alert->rule][1].($note ? ": {$note}" : ''), $by),
            'release' => $this->payouts->holdPartner($p, null, $by),
            'pause_code' => ReferralCode::query()->where('partner_id', $p->id)->update(['paused_at' => now()]),
            'take_back_seats' => Seat::query()->whereIn('id', (array) ($alert->evidence['seats'] ?? []))->where('status', 'assigned')
                ->update(['status' => 'available', 'phone' => null, 'label' => null, 'assigned_at' => null]),
            'dismiss' => null,
        };
        $alert->update(['status' => $action === 'dismiss' || $action === 'release' ? 'dismissed' : 'actioned', 'action' => $action, 'note' => $note,
            'resolved_by' => $by->id, 'resolved_at' => now()]);
        AuditLog::record('misuse.'.$action, $alert, ['partner_id' => $p?->id, 'rule' => $alert->rule], 'user', $by->id);
    }
}
