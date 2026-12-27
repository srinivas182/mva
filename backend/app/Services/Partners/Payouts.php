<?php

namespace App\Services\Partners;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Partner;
use App\Models\PartnerLedger;
use App\Models\PayoutItem;
use App\Models\PayoutRun;
use App\Models\User;
use App\Services\Billing\RazorpayX;
use App\Services\Billing\Referrals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 9D: monthly partner payouts. On the payout day a run lists every active partner with at
 * least the minimum available; partners without verified KYC or on hold are listed as held, with
 * the reason. HQ reviews, approves (a second HQ person too above the limit), then pays through
 * RazorpayX or by bank transfer with the UTR typed in. Each paid item writes the ledger (payout and
 * TDS) and becomes a statement line for the partner.
 *
 * TDS: section 393 of the Income-tax Act, 2025 (section 194H of the 1961 Act until 31 March 2026):
 * once a partner's commission in the financial year passes the threshold, TDS is due on the whole
 * year's commission, so the first deduction catches up. 20% when no PAN. GST-registered partners are
 * paid 18% GST on top of the commission against their own GST invoice; TDS is on the commission only.
 * Rates and limits are HQ settings, to confirm with the accountant.
 */
class Payouts
{
    public const DEFAULTS = ['day' => 5, 'min_inr' => 500, 'second_approver_above_inr' => 100000, 'no_pan_tds_pct' => 20.0, 'gst_pct' => 18, 'payout_hold_hours' => 48];

    public function __construct(private readonly Referrals $referrals, private readonly RazorpayX $x) {}

    public static function settings(): array
    {
        $r = Referrals::settings();

        return array_merge(self::DEFAULTS, ['tds_pct' => (float) $r['tds_pct'], 'tds_threshold_inr' => (int) $r['tds_threshold_inr']], (array) AppSetting::get('payouts.settings', []));
    }

    public static function financialYearStart(?CarbonImmutable $at = null): CarbonImmutable
    {
        $at = ($at ?? CarbonImmutable::now())->timezone('Asia/Kolkata');

        return ($at->month >= 4 ? $at->setDate($at->year, 4, 1) : $at->setDate($at->year - 1, 4, 1))->startOfDay();
    }

    /** @return array{tds: int, pct: float} the TDS on this commission, given what was paid earlier this financial year */
    public function tdsFor(Partner $partner, int $commissionPaise): array
    {
        $s = self::settings();
        $pan = ((array) $partner->payout)['pan'] ?? null;
        if (! $pan) {
            return ['tds' => (int) round($commissionPaise * $s['no_pan_tds_pct'] / 100), 'pct' => (float) $s['no_pan_tds_pct']];
        }
        $since = self::financialYearStart()->utc();
        $rows = PartnerLedger::query()->where('partner_id', $partner->id)->whereIn('kind', ['payout', 'tds'])->where('created_at', '>=', $since)->get();
        $earlier = -(int) $rows->sum('amount_paise'); // commission paid this year (payout + TDS rows)
        $deducted = -(int) $rows->where('kind', 'tds')->sum('amount_paise');
        $year = $earlier + $commissionPaise;
        if ($year <= $s['tds_threshold_inr'] * 100) {
            return ['tds' => 0, 'pct' => 0.0];
        }
        $due = (int) round($year * $s['tds_pct'] / 100) - $deducted;

        return ['tds' => max(0, min($due, $commissionPaise)), 'pct' => (float) $s['tds_pct']];
    }

    /** What the partner itself is told about a hold: never an accusation. */
    public const PARTNER_HOLD_TEXT = 'Some earnings are on hold while we check them. We will contact you within 7 days.';

    /** Why a partner cannot be paid now, or null. */
    public function holdReason(Partner $partner): ?string
    {
        return match (true) {
            ! $partner->active => 'The partner is switched off.',
            $partner->payouts_held_at !== null => 'On hold: '.($partner->payouts_hold_reason ?: 'being checked.'),
            // Sprint 26C: a safety wait after bank, UPI or PAN details change.
            $partner->payout_changed_at !== null && now()->lt($partner->payout_changed_at->copy()->addHours((int) self::settings()['payout_hold_hours'])) => 'Payout details changed on '.$partner->payout_changed_at->timezone('Asia/Kolkata')->format('d M, H:i').': a safety wait until '
                    .$partner->payout_changed_at->copy()->addHours((int) self::settings()['payout_hold_hours'])->timezone('Asia/Kolkata')->format('d M, H:i').'.',
            $partner->kyc_status !== 'verified' => match ($partner->kyc_status) {
                'submitted' => 'KYC is being checked.', 'rejected' => 'KYC needs correcting.', default => 'KYC not given yet.',
            },
            default => null,
        };
    }

    /** Creates (or returns) the month's run. Safe to call every day; only acts once per month. */
    public function createRun(?CarbonImmutable $now = null, bool $early = false): ?PayoutRun
    {
        $now = ($now ?? CarbonImmutable::now())->timezone('Asia/Kolkata');
        $month = $now->format('Y-m');
        if (! $early && $now->day < (int) self::settings()['day']) {
            return null;
        }
        $existing = PayoutRun::query()->where('month', $month)->first();
        if ($existing) {
            return $existing;
        }
        $min = (int) self::settings()['min_inr'] * 100;
        $gstPct = (int) self::settings()['gst_pct'];

        return DB::transaction(function () use ($month, $min, $gstPct) {
            $run = PayoutRun::query()->create(['month' => $month, 'status' => 'review']);
            foreach (Partner::query()->orderBy('name')->get() as $partner) {
                $available = $this->referrals->balance($partner)['available'];
                if ($available < $min) {
                    continue;
                }
                $item = $this->figures($partner, $available, $gstPct);
                $reason = $this->holdReason($partner);
                PayoutItem::query()->create($item + ['payout_run_id' => $run->id, 'partner_id' => $partner->id, 'status' => $reason ? 'held' : 'pending', 'hold_reason' => $reason]);
            }
            $this->total($run);
            AuditLog::record('payouts.run_created', $run, ['items' => $run->items()->count()]);

            return $run;
        });
    }

    private function figures(Partner $partner, int $commission, int $gstPct): array
    {
        $tds = $this->tdsFor($partner, $commission);
        $gst = ! empty(((array) $partner->payout)['gstin']) ? (int) round($commission * $gstPct / 100) : 0;

        return ['commission_paise' => $commission, 'gst_paise' => $gst, 'tds_paise' => $tds['tds'], 'tds_pct' => $tds['pct'], 'net_paise' => $commission + $gst - $tds['tds']];
    }

    private function total(PayoutRun $run): void
    {
        $run->update(['total_paise' => (int) $run->items()->whereIn('status', ['pending', 'paid'])->sum('net_paise')]);
    }

    /** HQ holds (or releases) all payouts for a partner; Sprint 9E misuse alerts use this too. */
    public function holdPartner(Partner $partner, ?string $reason, ?User $by): void
    {
        $partner->update($reason ? ['payouts_held_at' => now(), 'payouts_hold_reason' => $reason] : ['payouts_held_at' => null, 'payouts_hold_reason' => null]);
        AuditLog::record($reason ? 'partner.payouts_held' : 'partner.payouts_released', $partner, ['reason' => $reason], $by ? 'user' : 'system', $by?->id);
        if ($reason) {
            PayoutItem::query()->where('partner_id', $partner->id)->where('status', 'pending')->whereNull('razorpayx_payout_id')
                ->whereHas('run', fn ($q) => $q->whereIn('status', ['review', 'approved']))->update(['status' => 'held', 'hold_reason' => 'On hold: '.$reason]);
        }
    }

    public function hold(PayoutItem $item, string $reason): void
    {
        abort_unless($item->status === 'pending' && $item->run->status === 'review', 409);
        $item->update(['status' => 'held', 'hold_reason' => $reason]);
        $this->total($item->run);
    }

    /** Puts a held item back in the run, if the reason has gone (KYC verified, hold lifted). */
    public function release(PayoutItem $item): void
    {
        abort_unless($item->status === 'held' && $item->run->status === 'review', 409);
        $reason = $this->holdReason($item->partner);
        if ($reason) {
            throw ValidationException::withMessages(['item' => $reason]);
        }
        $item->update(['status' => 'pending', 'hold_reason' => null] + $this->figures($item->partner, $this->referrals->balance($item->partner)['available'], (int) self::settings()['gst_pct']));
        $this->total($item->run);
    }

    /** First approval; above the limit a second, different HQ person approves too. */
    public function approve(PayoutRun $run, User $by): PayoutRun
    {
        abort_unless($run->status === 'review', 409);
        $needsTwo = $run->total_paise > (int) self::settings()['second_approver_above_inr'] * 100;
        if (! $run->approved_by) {
            $run->update(['approved_by' => $by->id, 'approved_at' => now()] + ($needsTwo ? [] : ['status' => 'approved']));
        } elseif ($needsTwo) {
            if ($run->approved_by === $by->id) {
                throw ValidationException::withMessages(['run' => 'Runs above ₹'.number_format(self::settings()['second_approver_above_inr']).' need a second HQ person to approve.']);
            }
            $run->update(['second_approved_by' => $by->id, 'second_approved_at' => now(), 'status' => 'approved']);
        }
        AuditLog::record('payouts.approved', $run, ['total_paise' => $run->total_paise, 'second' => (bool) $run->second_approved_by], 'user', $by->id);

        return $run->fresh();
    }

    /** Records a bank transfer for one item (HQ types the UTR). */
    public function markPaid(PayoutItem $item, string $reference, ?string $partnerInvoiceNo, ?User $by): PayoutItem
    {
        abort_unless($item->status === 'pending' && $item->run->status === 'approved', 409);
        if ($item->gst_paise > 0 && ! ($partnerInvoiceNo ?: $item->partner_invoice_no)) {
            throw ValidationException::withMessages(['partner_invoice_no' => 'This partner is GST-registered: record their GST invoice number first.']);
        }

        return $this->settle($item, $reference, $partnerInvoiceNo ?: $item->partner_invoice_no, $by);
    }

    private function settle(PayoutItem $item, string $reference, ?string $partnerInvoiceNo, ?User $by): PayoutItem
    {
        return DB::transaction(function () use ($item, $reference, $partnerInvoiceNo, $by) {
            $item = PayoutItem::query()->with('run', 'partner')->lockForUpdate()->findOrFail($item->id);
            if ($item->status === 'paid') {
                return $item;
            }
            if ($this->referrals->balance($item->partner)['available'] < $item->commission_paise) {
                $item->update(['status' => 'failed', 'hold_reason' => 'Earnings changed since the run (a refund reversed some). Not paid; it comes back next month.']);

                return $item;
            }
            $note = 'Payout '.$item->run->month;
            PartnerLedger::query()->create(['partner_id' => $item->partner_id, 'kind' => 'payout', 'amount_paise' => -($item->commission_paise - $item->tds_paise),
                'reference' => $reference, 'created_by' => $by?->id, 'note' => $note.($item->gst_paise ? ' (plus ₹'.number_format($item->gst_paise / 100, 2).' GST, invoice '.$partnerInvoiceNo.')' : '')]);
            if ($item->tds_paise > 0) {
                PartnerLedger::query()->create(['partner_id' => $item->partner_id, 'kind' => 'tds', 'amount_paise' => -$item->tds_paise, 'reference' => $reference,
                    'created_by' => $by?->id, 'note' => 'TDS '.rtrim(rtrim(number_format($item->tds_pct, 2), '0'), '.').'% u/s 393 (194H)']);
            }
            $item->update(['status' => 'paid', 'reference' => $reference, 'partner_invoice_no' => $partnerInvoiceNo, 'paid_at' => now()]);
            if (! $item->run->items()->where('status', 'pending')->exists()) {
                $item->run->update(['status' => 'paid']);
            }
            AuditLog::record('payouts.item_paid', $item, ['net_paise' => $item->net_paise, 'reference' => $reference], $by ? 'user' : 'system', $by?->id);

            return $item->fresh();
        });
    }

    /** Sends every pending item through RazorpayX (approved runs only). Results arrive by webhook. */
    public function payThroughRazorpayX(PayoutRun $run): int
    {
        abort_unless($run->status === 'approved' && $this->x->connected(), 409);
        $sent = 0;
        foreach ($run->items()->with('partner')->where('status', 'pending')->whereNull('razorpayx_payout_id')->get() as $item) {
            // Sprint 26C: checked again at the moment of paying: details may have changed since HQ approved the run.
            if ($reason = $this->holdReason($item->partner)) {
                $item->update(['status' => 'held', 'hold_reason' => $reason]);

                continue;
            }
            if (! $item->partner->kyc_fund_account_id) {
                $item->update(['hold_reason' => 'No RazorpayX fund account (KYC checked by document): pay by bank transfer and type the UTR.']);

                continue;
            }
            if ($item->gst_paise > 0 && ! $item->partner_invoice_no) {
                $item->update(['hold_reason' => 'Record the partner\'s GST invoice number first.']);

                continue;
            }
            $type = ((array) $item->partner->payout)['type'] ?? 'bank';
            $r = $this->x->payout($item->partner->kyc_fund_account_id, $item->net_paise, $type === 'upi' ? 'UPI' : 'IMPS', 'mva-payout-'.$item->id, 'MVA partner payout');
            $item->update(['razorpayx_payout_id' => $r['id'], 'hold_reason' => null]);
            $sent++;
        }

        return $sent;
    }

    /** RazorpayX webhook: payout.processed / payout.reversed / payout.failed; fund_account.validation.completed. */
    public function webhook(array $event): string
    {
        $type = (string) ($event['event'] ?? '');
        if ($type === 'fund_account.validation.completed') {
            $id = $event['payload']['fund_account.validation']['entity']['id'] ?? null;
            $partner = $id ? Partner::query()->where('kyc_validation_id', $id)->first() : null;
            if ($partner) {
                app(Kyc::class)->refresh($partner);
            }

            return $partner ? 'kyc' : 'unknown';
        }
        $p = $event['payload']['payout']['entity'] ?? null;
        $item = $p ? PayoutItem::query()->where('razorpayx_payout_id', $p['id'] ?? '')->first() : null;
        if (! $item) {
            return 'unknown';
        }

        if ($type === 'payout.processed') {
            $this->settle($item, (string) ($p['utr'] ?? $p['id']), $item->partner_invoice_no, null);

            return 'paid';
        }
        if (in_array($type, ['payout.reversed', 'payout.failed', 'payout.rejected'], true) && $item->status === 'pending') {
            $why = $p['failure_reason'] ?? ($p['status_details']['description'] ?? 'unknown reason');
            $item->update(['razorpayx_payout_id' => null, 'hold_reason' => "RazorpayX could not pay ({$why}). Try again, or pay by transfer and type the UTR."]);

            return 'failed';
        }

        return 'ignored';
    }

    /** The quarter's TDS lines for the accountant's return (CSV rows). */
    public function tdsRows(string $quarter): array
    {
        [$fy, $q] = explode('-Q', $quarter) + [null, null];
        $start = CarbonImmutable::create((int) $fy, 4, 1, 0, 0, 0, 'Asia/Kolkata')->addMonths(((int) $q - 1) * 3);
        $end = $start->addMonths(3);
        $items = PayoutItem::query()->with('partner', 'run')->where('status', 'paid')->whereBetween('paid_at', [$start->utc(), $end->utc()])->orderBy('paid_at')->get();

        return $items->map(fn (PayoutItem $i) => [
            'partner' => $i->partner->name, 'pan' => ((array) $i->partner->payout)['pan'] ?? '', 'section' => '393 (194H)',
            'paid_on' => $i->paid_at->timezone('Asia/Kolkata')->format('Y-m-d'), 'commission' => number_format($i->commission_paise / 100, 2, '.', ''),
            'tds_pct' => $i->tds_pct, 'tds' => number_format($i->tds_paise / 100, 2, '.', ''), 'gst' => number_format($i->gst_paise / 100, 2, '.', ''),
            'net' => number_format($i->net_paise / 100, 2, '.', ''), 'reference' => $i->reference, 'partner_invoice' => $i->partner_invoice_no,
        ])->all();
    }
}
