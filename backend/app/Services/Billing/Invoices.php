<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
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

    public function issue(Payment $payment, string $kind = 'invoice'): Invoice
    {
        $existing = Invoice::query()->where('payment_id', $payment->id)->where('kind', $kind)->first();
        if ($existing) {
            return $existing;
        }
        $settings = Billing::settings();
        $seller = $settings['seller'] + ['state_code' => config('billing.states')[$settings['seller']['state']] ?? null];
        $state = $payment->state ?: $payment->student->profile?->state ?: $seller['state'];
        $split = self::split($payment->amount_paise, $state === $seller['state'], (int) config('billing.gst_pct'));
        $package = $payment->package;
        $description = $package
            ? $package->name.($package->billing === 'monthly' ? ', one month' : (str_contains($package->name, "{$package->months} months") ? '' : ", {$package->months} months"))
            : 'Mayura Virtual Academy access';
        $at = $payment->refunded_at && $kind === 'credit_note' ? $payment->refunded_at : ($payment->paid_at ?? now());
        $fy = self::financialYear($at);

        return DB::transaction(function () use ($payment, $kind, $seller, $state, $split, $description, $at, $fy, $settings) {
            $sequence = (int) Invoice::query()->where('financial_year', $fy)->lockForUpdate()->max('sequence') + 1;
            $prefix = $kind === 'credit_note' ? $settings['invoice_prefix'].'-CN' : $settings['invoice_prefix'];

            return Invoice::query()->create([
                'number' => sprintf('%s/%s/%06d', $prefix, $fy, $sequence), 'financial_year' => $fy, 'sequence' => $sequence,
                'payment_id' => $payment->id, 'student_id' => $payment->student_id, 'kind' => $kind,
                'seller' => $seller,
                'buyer' => ['name' => $payment->student->name ?: 'Student', 'phone' => $payment->student->phone, 'state' => $state, 'state_code' => config('billing.states')[$state] ?? null],
                'description' => $description, 'sac' => config('billing.sac'),
                'taxable_paise' => $split['taxable'], 'cgst_paise' => $split['cgst'], 'sgst_paise' => $split['sgst'], 'igst_paise' => $split['igst'],
                'total_paise' => $payment->amount_paise, 'issued_at' => $at,
            ]);
        });
    }

    /** The PDF the student downloads (and HQ keeps). */
    public function pdf(Invoice $invoice): string
    {
        return Pdf::loadView('billing.invoice', ['invoice' => $invoice])->setPaper('a4')->output();
    }
}
