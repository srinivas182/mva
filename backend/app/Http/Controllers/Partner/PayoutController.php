<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\PartnerLedger;
use App\Models\PayoutItem;
use App\Services\Billing\Referrals;
use App\Services\Partners\Kyc;
use App\Services\Partners\Payouts;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sprint 9D: the partner owner's KYC, payouts and statements. */
class PayoutController extends Controller
{
    public function index(Request $request, Referrals $referrals, Payouts $payouts): Response
    {
        $p = $request->user()->partner;
        $s = Payouts::settings();

        return Inertia::render('partner/payouts', [
            'kyc' => Kyc::summary($p),
            'balance' => $referrals->balance($p),
            'hold' => $p->payouts_held_at ? Payouts::PARTNER_HOLD_TEXT : $payouts->holdReason($p),
            'rules' => ['day' => $s['day'], 'min_inr' => $s['min_inr'], 'tds_pct' => $s['tds_pct'], 'tds_threshold_inr' => $s['tds_threshold_inr'], 'gst_pct' => $s['gst_pct']],
            'payouts' => PayoutItem::query()->with('run:id,month')->where('partner_id', $p->id)->latest('id')->limit(36)->get()->map(fn (PayoutItem $i) => [
                'id' => $i->id, 'month' => $i->run->month, 'commission' => $i->commission_paise / 100, 'gst' => $i->gst_paise / 100, 'tds' => $i->tds_paise / 100,
                'net' => $i->net_paise / 100, 'status' => $i->status,
                'reason' => $i->status === 'held' ? (str_starts_with((string) $i->hold_reason, 'On hold') ? Payouts::PARTNER_HOLD_TEXT : $i->hold_reason) : ($i->status === 'failed' ? $i->hold_reason : null),
                'reference' => $i->status === 'paid' ? $i->reference : null, 'paid' => $i->paid_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ]),
            'years' => collect(range(0, 2))->map(fn ($n) => Payouts::financialYearStart()->subYears($n)->year)->all(),
        ]);
    }

    public function kyc(Request $request, Kyc $kyc): RedirectResponse
    {
        $d = $request->validate([
            'pan' => ['required', 'regex:/^[A-Za-z]{5}[0-9]{4}[A-Za-z]$/'], 'pan_name' => ['required', 'string', 'max:120'],
            'gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z][1-9A-Za-z][Zz][0-9A-Za-z]$/'],
            'type' => ['required', 'in:bank,upi'], 'holder' => ['required', 'string', 'max:120'],
            'bank_account' => ['required_if:type,bank', 'nullable', 'regex:/^[0-9]{9,18}$/'], 'ifsc' => ['required_if:type,bank', 'nullable', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'upi' => ['required_if:type,upi', 'nullable', 'regex:/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z]{2,64}$/'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'confirm' => ['accepted'],
        ], [
            'pan.regex' => 'A PAN has 10 characters, like ABCDE1234F.', 'ifsc.regex' => 'An IFSC has 11 characters, like HDFC0001234.',
            'bank_account.regex' => 'The account number should be 9 to 18 digits.', 'upi.regex' => 'That does not look like a UPI ID (name@bank).',
            'confirm.accepted' => 'Please confirm the account is in the partner\'s own name.',
        ]);
        $kyc->submit($request->user()->partner, $d, $request->file('document'), $request->user());

        return back()->with('success', 'Thank you. We are checking your details; payouts start once they are verified.');
    }

    /** The financial year's statement: every earning, reversal, payout and TDS line. */
    public function statement(Request $request, int $year): StreamedResponse
    {
        $p = $request->user()->partner;
        $from = CarbonImmutable::create($year, 4, 1, 0, 0, 0, 'Asia/Kolkata');
        $rows = PartnerLedger::query()->where('partner_id', $p->id)->whereBetween('created_at', [$from->utc(), $from->addYear()->utc()])->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'What', 'Amount (Rs)', 'Available from', 'Reference', 'Note']);
            $what = ['earning' => 'Commission earned', 'reversal' => 'Reversed (refund)', 'payout' => 'Paid to you', 'tds' => 'TDS deducted for you'];
            foreach ($rows as $l) {
                fputcsv($out, [$l->created_at->timezone('Asia/Kolkata')->format('Y-m-d'), $what[$l->kind] ?? $l->kind, number_format($l->amount_paise / 100, 2, '.', ''),
                    $l->available_at?->timezone('Asia/Kolkata')->format('Y-m-d'), $l->reference, $l->note]);
            }
            fclose($out);
        }, Str::slug($p->name)."-statement-{$year}-".substr((string) ($year + 1), 2).'.csv', ['Content-Type' => 'text/csv']);
    }
}
