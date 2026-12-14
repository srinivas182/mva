<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SeatOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

/**
 * GST tax invoices (Sprint 7C), issued by MCSpoorthi IT Solutions Pvt Ltd (trading as Mayura
 * Consultancy Services). SAC 999293 at 18%: CGST 9% + SGST 9% when the student is in the seller's
 * state, otherwise IGST 18%. Numbers run per financial year (April–March) without gaps; an issued
 * invoice is never changed — a refund gets a credit note instead.
 */
class Invoices
{
    public static function financialYear(\DateTimeInterface $at): string
    {
        $y = (int) $at->format('Y');
        $start = (int) $at->format('n') >= 4 ? $y : $y - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    /** @return array{taxable:int, cgst:int, sgst:int, igst:int} all in paise */
    public static function split(int $totalPaise, bool $sameState, int $gstPct = 18): array
    {
        $taxable = (int) round($totalPaise * 100 / (100 + $gstPct));
        $tax = $totalPaise - $taxable;
        if ($sameState) {
            $cgst = intdiv($tax, 2);

            return ['taxable' => $taxable, 'cgst' => $cgst, 'sgst' => $tax - $cgst, 'igst' => 0];
        }

        return ['taxable' => $taxable, 'cgst' => 0, 'sgst' => 0, 'igst' => $tax];
    }

    /**
     * @param  int|null  $amountPaise  for a partial credit note (e.g. referral cashback); default the whole payment
     * @param  string|null  $reference  what a credit note is for, e.g. referral:12; one document per reference
     */
    public function issue(Payment $payment, string $kind = 'invoice', ?int $amountPaise = null, ?string $reference = null): Invoice
    {
        $existing = Invoice::query()->where('payment_id', $payment->id)->where('kind', $kind)->where('reference', $reference)->first();
        if ($existing) {
            return $existing;
        }
        $settings = Billing::settings();
        $seller = $settings['seller'] + ['state_code' => config('billing.states')[$settings['seller']['state']] ?? null];
        $state = $payment->state ?: $payment->student->profile?->state ?: $seller['state'];
        $total = $amountPaise ?? $payment->amount_paise;
        $split = self::split($total, $state === $seller['state'], (int) config('billing.gst_pct'));
        $package = $payment->package;
        $description = $package
            ? $package->name.($package->billing === 'monthly' ? ', one month' : (str_contains($package->name, "{$package->months} months") ? '' : ", {$package->months} months"))
            : 'Mayura Virtual Academy access';
        $at = $kind === 'credit_note' ? ($reference ? now() : ($payment->refunded_at ?? now())) : ($payment->paid_at ?? now());
        if ($reference && str_starts_with($reference, 'referral:')) {
            $description = 'Referral cashback on '.$description;
        }
        $fy = self::financialYear($at);

        return DB::transaction(function () use ($payment, $kind, $seller, $state, $split, $description, $at, $fy, $settings, $total, $reference) {
            $sequence = (int) Invoice::query()->where('financial_year', $fy)->where('kind', $kind)->lockForUpdate()->max('sequence') + 1;
            $prefix = $kind === 'credit_note' ? $settings['invoice_prefix'].'-CN' : $settings['invoice_prefix'];

            return Invoice::query()->create([
                'number' => sprintf('%s/%s/%06d', $prefix, $fy, $sequence), 'financial_year' => $fy, 'sequence' => $sequence,
                'payment_id' => $payment->id, 'student_id' => $payment->student_id, 'kind' => $kind, 'reference' => $reference,
                'seller' => $seller,
                'buyer' => ['name' => $payment->student->name ?: 'Student', 'phone' => $payment->student->phone, 'state' => $state, 'state_code' => config('billing.states')[$state] ?? null],
                'description' => $description, 'sac' => config('billing.sac'),
                'taxable_paise' => $split['taxable'], 'cgst_paise' => $split['cgst'], 'sgst_paise' => $split['sgst'], 'igst_paise' => $split['igst'],
                'total_paise' => $total, 'issued_at' => $at,
            ]);
        });
    }

    /**
     * Sprint 9C: the B2B tax invoice for a partner's seat order (buyer's GSTIN when registered).
     * Same invoice series as students' invoices, so numbers run without gaps.
     */
    public function issueForSeats(SeatOrder $order): Invoice
    {
        $existing = Invoice::query()->where('seat_order_id', $order->id)->where('kind', 'invoice')->first();
        if ($existing) {
            return $existing;
        }
        $settings = Billing::settings();
        $seller = $settings['seller'] + ['state_code' => config('billing.states')[$settings['seller']['state']] ?? null];
        $buyer = $order->buyer;
        $split = self::split($order->amount_paise, $buyer['state'] === $seller['state'], (int) config('billing.gst_pct'));
        $at = $order->paid_at ?? now();
        $fy = self::financialYear($at);
        $pkg = $order->package;
        $description = "{$order->seats} seats: {$pkg->name}".(str_contains($pkg->name, "{$pkg->months} month") ? '' : ", {$pkg->months} months each")
            .' at ₹'.number_format($order->amount_paise / 100 / $order->seats, 2).' a seat (partner price, '.rtrim(rtrim(number_format($order->discount_pct, 2), '0'), '.').'% off)';

        return DB::transaction(function () use ($order, $seller, $buyer, $split, $description, $at, $fy, $settings) {
            $sequence = (int) Invoice::query()->where('financial_year', $fy)->where('kind', 'invoice')->lockForUpdate()->max('sequence') + 1;

            return Invoice::query()->create([
                'number' => sprintf('%s/%s/%06d', $settings['invoice_prefix'], $fy, $sequence), 'financial_year' => $fy, 'sequence' => $sequence,
                'payment_id' => null, 'student_id' => null, 'seat_order_id' => $order->id, 'kind' => 'invoice', 'reference' => 'seats:'.$order->id,
                'seller' => $seller,
                'buyer' => ['name' => $buyer['name'], 'gstin' => $buyer['gstin'] ?? null, 'address' => $buyer['address'] ?? null, 'phone' => $buyer['phone'] ?? null,
                    'state' => $buyer['state'], 'state_code' => config('billing.states')[$buyer['state']] ?? null],
                'description' => $description, 'sac' => config('billing.sac'),
                'taxable_paise' => $split['taxable'], 'cgst_paise' => $split['cgst'], 'sgst_paise' => $split['sgst'], 'igst_paise' => $split['igst'],
                'total_paise' => $order->amount_paise, 'issued_at' => $at,
            ]);
        });
    }

    /** The PDF the student downloads (and HQ keeps). */
    public function pdf(Invoice $invoice): string
    {
        return Pdf::loadView('billing.invoice', ['invoice' => $invoice])->setPaper('a4')->output();
    }
}
