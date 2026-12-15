<?php

namespace App\Services\Partners;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Package;
use App\Models\Partner;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing\Access;
use App\Services\Billing\Billing;
use App\Services\Billing\Invoices;
use App\Services\Billing\Razorpay;
use App\Services\Billing\Referrals;
use App\Services\College\Batches;
use App\Services\Identity\Phone;
use App\Services\Messaging\Messenger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 9C: seats. A partner buys seats of a one-time package at a partner price (discount tiers set
 * by HQ, never deeper than the margin floor allows), pays by bank transfer against a proforma or a
 * Razorpay payment link, and gets a B2B GST invoice. Seats go to students by phone number (with a
 * WhatsApp or SMS invite) or as printed codes. A student redeems one seat; the plan starts that day.
 * Unused seats can be taken back (within a day, to fix a typo, or after 30 days unused) and lapse
 * 12 months after purchase. No commission is paid on a partner's own seats.
 */
class Seats
{
    public const DEFAULTS = ['tiers' => [[25, 10.0], [100, 15.0], [500, 20.0]], 'min_seats' => 10, 'max_seats' => 5000, 'expiry_months' => 12, 'takeback_days' => 30];

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly Referrals $referrals,
        private readonly Razorpay $razorpay,
        private readonly Invoices $invoices,
        private readonly Access $access,
        private readonly Messenger $messenger,
    ) {}

    public static function settings(): array
    {
        $s = array_merge(self::DEFAULTS, (array) AppSetting::get('seats.settings', []));
        usort($s['tiers'], fn ($a, $b) => $a[0] <=> $b[0]);

        return $s;
    }

    public static function normalise(string $code): string
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return str_starts_with($c, 'SEAT') && strlen($c) === 12 ? 'SEAT-'.substr($c, 4, 4).'-'.substr($c, 8) : $c;
    }

    public static function looksLikeSeat(string $code): bool
    {
        return str_starts_with(self::normalise($code), 'SEAT-');
    }

    /** The partner discount for this many seats, capped by today's margin floor. */
    public function discountFor(int $seats): float
    {
        $pct = 0.0;
        foreach (self::settings()['tiers'] as [$min, $tierPct]) {
            if ($seats >= $min) {
                $pct = (float) $tierPct;
            }
        }

        return min($pct, $this->referrals->maxSharePct());
    }

    /** @return Collection<int, Package> the plans a partner can buy seats of (one-time plans only) */
    public function packages(): Collection
    {
        return Package::query()->where('active', true)->where('billing', '!=', 'monthly')
            ->when(Billing::settings()['yearly_only'], fn ($q) => $q->where('months', 12)) // Sprint 11D
            ->orderBy('sort')->get();
    }

    public function quote(Package $package, int $seats): array
    {
        $pct = $this->discountFor($seats);
        $perSeat = (int) round($package->price_inr * (100 - $pct) / 100); // whole rupees, incl. GST

        return ['seats' => $seats, 'list_price_inr' => $package->price_inr, 'discount_pct' => $pct, 'per_seat_inr' => $perSeat, 'total_inr' => $perSeat * $seats];
    }

    public function order(Partner $partner, Package $package, int $seats, string $method, array $buyer, User $by): SeatOrder
    {
        $s = self::settings();
        abort_unless($package->active && $package->billing !== 'monthly', 422);
        if ($seats < $s['min_seats'] || $seats > $s['max_seats']) {
            throw ValidationException::withMessages(['seats' => "Seats are bought from {$s['min_seats']} to {$s['max_seats']} at a time."]);
        }
        if (! empty($buyer['gstin']) && substr($buyer['gstin'], 0, 2) !== (config('billing.states')[$buyer['state']] ?? '')) {
            throw ValidationException::withMessages(['gstin' => 'The GSTIN does not match the state chosen.']);
        }
        if ($method === 'razorpay' && ! $this->razorpay->connected()) {
            throw ValidationException::withMessages(['method' => 'Online payment is not open yet. Choose bank transfer.']);
        }
        $q = $this->quote($package, $seats);
        $order = SeatOrder::query()->create([
            'partner_id' => $partner->id, 'package_id' => $package->id, 'seats' => $seats, 'list_price_inr' => $q['list_price_inr'], 'discount_pct' => $q['discount_pct'],
            'amount_paise' => $q['total_inr'] * 100, 'status' => 'awaiting_payment', 'method' => $method, 'buyer' => $buyer, 'created_by' => $by->id,
        ]);
        if ($method === 'razorpay') {
            $link = $this->razorpay->createPaymentLink($order->amount_paise, 'seats-'.$order->id, "{$seats} seats: {$package->name} (Mayura Virtual Academy)",
                ['name' => $buyer['name'], 'email' => $partner->email, 'contact' => $partner->phone], ['seat_order_id' => (string) $order->id], route('partner.seats'));
            $order->update(['razorpay_link_id' => $link['id'] ?? null, 'razorpay_link_url' => $link['short_url'] ?? null]);
        }
        AuditLog::record('seats.ordered', $order, ['seats' => $seats, 'method' => $method], 'user', $by->id);

        return $order;
    }

    /** The money arrived (HQ typed the UTR, or Razorpay's webhook): make the seats and the invoice. Safe to call twice. */
    public function markPaid(SeatOrder $order, ?string $utr = null, ?string $razorpayPaymentId = null, ?User $by = null): SeatOrder
    {
        return DB::transaction(function () use ($order, $utr, $razorpayPaymentId, $by) {
            $order = SeatOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status === 'paid') {
                return $order;
            }
            abort_unless($order->status === 'awaiting_payment', 409);
            $order->update([
                'status' => 'paid', 'paid_at' => now(), 'utr' => $utr ?? $order->utr, 'razorpay_payment_id' => $razorpayPaymentId ?? $order->razorpay_payment_id,
                'expires_at' => now()->addMonthsNoOverflow((int) self::settings()['expiry_months']), 'confirmed_by' => $by?->id,
            ]);
            for ($i = 0; $i < $order->seats; $i++) {
                Seat::query()->create(['seat_order_id' => $order->id, 'sponsorship_id' => $order->sponsorship_id, 'partner_id' => $order->partner_id, 'code' => $this->newCode(), 'status' => 'available']);
            }
            $this->invoices->issueForSeats($order);
            if ($order->sponsorship_id) { // Sprint 11: the college's confirmed students start
                app(Sponsorships::class)->paid($order);
            }
            AuditLog::record('seats.paid', $order, ['utr' => $utr, 'razorpay' => $razorpayPaymentId], $by ? 'user' : 'system', $by?->id);

            return $order->fresh();
        });
    }

    public function cancel(SeatOrder $order, User $by): void
    {
        abort_unless($order->status === 'awaiting_payment', 409);
        $order->update(['status' => 'cancelled']);
        AuditLog::record('seats.cancelled', $order, [], 'user', $by->id);
    }

    /**
     * Gives seats to phone numbers and sends each an invite with its code.
     *
     * @param  list<array{phone: string, label?: string|null}>  $people
     * @return array{given: int, skipped: list<string>}
     */
    public function assign(Partner $partner, array $people, ?int $batchId = null): array
    {
        $given = 0;
        $skipped = [];
        foreach ($people as $p) {
            $phone = Phone::normalise((string) $p['phone']);
            if (! $phone) {
                $skipped[] = $p['phone'].' (not a mobile number)';

                continue;
            }
            if (Seat::query()->where('partner_id', $partner->id)->where('phone', $phone)->whereIn('status', ['assigned', 'used'])->exists()) {
                $skipped[] = $p['phone'].' (already has a seat)';

                continue;
            }
            $seat = DB::transaction(function () use ($partner, $phone, $p, $batchId) {
                $seat = $this->available($partner)->whereNull('printed_at')->lockForUpdate()->first();
                $seat?->update(['status' => 'assigned', 'phone' => $phone, 'label' => $p['label'] ?? null, 'assigned_at' => now(), 'batch_id' => $batchId]);

                return $seat;
            });
            if (! $seat) {
                $skipped[] = $p['phone'].' (no seats left)';

                continue;
            }
            $this->invite($seat, $partner);
            $given++;
        }

        return ['given' => $given, 'skipped' => $skipped];
    }

    /** WhatsApp template "mva_seat_invite": {{1}} partner, {{2}} seat code, {{3}} how-to link. SMS if WhatsApp fails. */
    private function invite(Seat $seat, Partner $partner): void
    {
        $link = route('seat', ['code' => $seat->code]);
        $status = $this->messenger->whatsappTemplate($seat->phone, 'seat_invite_template', 'mva_seat_invite', [$partner->name, $seat->code, $link], 'seat_invite');
        if ($status === 'failed') {
            $this->messenger->smsTemplate($seat->phone, 'seat_invite_template_id', ['partner' => $partner->name, 'code' => $seat->code, 'link' => $link], 'seat_invite');
        }
    }

    /** Marks the next seats as printed (they then go to whoever holds the paper) and returns their codes. */
    public function print(Partner $partner, int $count, ?int $batchId = null): Collection
    {
        return DB::transaction(function () use ($partner, $count, $batchId) {
            $seats = $this->available($partner)->whereNull('printed_at')->limit($count)->lockForUpdate()->get();
            Seat::query()->whereIn('id', $seats->pluck('id'))->update(['printed_at' => now(), 'batch_id' => $batchId]);

            return $seats->pluck('code');
        });
    }

    public function takeBack(Seat $seat): void
    {
        abort_unless($seat->status === 'assigned', 409);
        $days = (int) self::settings()['takeback_days'];
        $age = $seat->assigned_at?->diffInHours(now()) ?? 0;
        if ($age > 24 && $age < $days * 24) {
            throw ValidationException::withMessages(['seat' => "A seat can be taken back within a day of giving it (to fix a mistake), or after {$days} days if it is still unused."]);
        }
        $seat->update(['status' => 'available', 'phone' => null, 'label' => null, 'assigned_at' => null, 'batch_id' => null]);
    }

    /** The student enters a seat code ("Have a code?"). */
    public function redeem(Student $student, string $input): array
    {
        $code = self::normalise($input);
        $fail = fn (string $m) => throw ValidationException::withMessages(['code' => $m]);

        return DB::transaction(function () use ($student, $code, $fail) {
            $seat = Seat::query()->with('order.package', 'partner')->where('code', $code)->lockForUpdate()->first();
            if (! $seat || $seat->sponsorship_id) { // sponsored seats go only through the college's confirmation
                $fail('That code is not right. Check the letters and try again.');
            }
            if ($seat->student_id === $student->id) {
                $fail('You have already used this seat.');
            }
            if ($seat->status === 'used') {
                $fail('This seat has already been used.');
            }
            if ($seat->status === 'expired' || ($seat->order->expires_at && $seat->order->expires_at->isPast())) {
                $seat->update(['status' => 'expired']);
                $fail('This seat has expired. Ask '.$seat->partner->name.' for a new one.');
            }
            if ($seat->phone && $seat->phone !== $student->phone) {
                $fail('This seat was given to another mobile number. Ask '.$seat->partner->name.' to check the number.');
            }
            if (Seat::query()->where('student_id', $student->id)->exists()) {
                $fail('You already have a seat. One seat per student.');
            }
            $seat->update(['status' => 'used', 'student_id' => $student->id, 'used_at' => now(), 'phone' => $seat->phone ?? $student->phone]);
            $sub = $this->access->extend($student, 'seat', $seat->order->package_id, (int) $seat->order->package->months);
            if ($seat->batch_id && ($batch = Batch::query()->find($seat->batch_id)) && $batch->active) {
                app(Batches::class)->invite($batch, $student, 'seat'); // Sprint 10A: still asks the student to agree
            }

            return ['days' => (int) $sub->starts_at->diffInDays($sub->ends_at), 'package' => $seat->order->package->name, 'until' => $sub->ends_at->toIso8601String(), 'from' => $seat->partner->name];
        });
    }

    /** Daily: unused seats past their order's expiry lapse. */
    public function expire(): int
    {
        $orders = SeatOrder::query()->where('status', 'paid')->where('expires_at', '<', now())->pluck('id');

        return Seat::query()->whereIn('seat_order_id', $orders)->whereIn('status', ['available', 'assigned'])->update(['status' => 'expired']);
    }

    public function counts(Partner $partner): array
    {
        $by = Seat::query()->where('partner_id', $partner->id)->whereNull('sponsorship_id')->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $printed = Seat::query()->where('partner_id', $partner->id)->whereNull('sponsorship_id')->where('status', 'available')->whereNotNull('printed_at')->count();

        return ['available' => (int) ($by['available'] ?? 0) - $printed, 'printed' => $printed, 'assigned' => (int) ($by['assigned'] ?? 0), 'used' => (int) ($by['used'] ?? 0), 'expired' => (int) ($by['expired'] ?? 0)];
    }

    private function available(Partner $partner)
    {
        return Seat::query()->where('partner_id', $partner->id)->whereNull('sponsorship_id')->where('status', 'available')
            ->whereHas('order', fn ($q) => $q->where('status', 'paid')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())))->orderBy('id');
    }

    private function newCode(): string
    {
        do {
            $c = 'SEAT-';
            for ($i = 0; $i < 8; $i++) {
                $c .= ($i === 4 ? '-' : '').self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Seat::query()->where('code', $c)->exists());

        return $c;
    }
}
