<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Partner;
use App\Models\PayoutItem;
use App\Models\PayoutRun;
use App\Services\Billing\RazorpayX;
use App\Services\Partners\Kyc;
use App\Services\Partners\Payouts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sprint 9D: HQ → Partner payouts: KYC checks, monthly runs, approvals, payments and TDS exports. */
class PayoutController extends Controller
{
    public function __construct(private readonly Payouts $payouts, private readonly Kyc $kyc) {}

    public function index(Request $request, RazorpayX $x): Response
    {
        $runs = PayoutRun::query()->latest('id')->limit(12)->get();
        $current = $runs->first(fn ($r) => $r->status !== 'paid') ?? $runs->first();
        $fy = Payouts::financialYearStart()->year;

        return Inertia::render('hq/payouts/index', [
            'settings' => Payouts::settings(),
            'razorpayx' => $x->connected(),
            'me' => $request->user()->id,
            'kyc' => Partner::query()->whereIn('kyc_status', ['submitted', 'rejected'])->orWhereNotNull('payouts_held_at')->orderBy('kyc_submitted_at')->get()->map(fn (Partner $p) => [
                'id' => $p->id, 'name' => $p->name, 'kyc' => Kyc::summary($p) + ['pan_full' => ((array) $p->payout)['pan'] ?? null, 'account_full' => ((array) $p->payout)['bank_account'] ?? null],
                'match' => $p->kyc_name_match, 'submitted' => $p->kyc_submitted_at?->timezone('Asia/Kolkata')->format('d M Y'), 'checking' => (bool) $p->kyc_validation_id,
                'held' => $p->payouts_hold_reason,
            ]),
            'run' => $current ? [
                'id' => $current->id, 'month' => $current->month, 'status' => $current->status, 'total' => $current->total_paise / 100,
                'approved_by' => $current->approved_by, 'second_approved_by' => $current->second_approved_by,
                'needs_two' => $current->total_paise > Payouts::settings()['second_approver_above_inr'] * 100,
                'items' => $current->items()->with('partner')->get()->map(fn (PayoutItem $i) => [
                    'id' => $i->id, 'partner' => $i->partner->name, 'commission' => $i->commission_paise / 100, 'gst' => $i->gst_paise / 100, 'tds' => $i->tds_paise / 100,
                    'tds_pct' => $i->tds_pct, 'net' => $i->net_paise / 100, 'status' => $i->status, 'reason' => $i->hold_reason, 'reference' => $i->reference,
                    'invoice' => $i->partner_invoice_no, 'gst_registered' => $i->gst_paise > 0, 'sent' => (bool) $i->razorpayx_payout_id,
                    'pay_to' => ((array) $i->partner->payout)['type'] === 'upi' ? ((array) $i->partner->payout)['upi'] : trim((((array) $i->partner->payout)['bank_account'] ?? '').' · '.(((array) $i->partner->payout)['ifsc'] ?? ''), ' ·'),
                ]),
            ] : null,
            'runs' => $runs->map(fn ($r) => ['id' => $r->id, 'month' => $r->month, 'status' => $r->status, 'total' => $r->total_paise / 100]),
            'quarters' => collect([$fy, $fy - 1])->flatMap(fn ($y) => collect([4, 3, 2, 1])->map(fn ($q) => "{$y}-Q{$q}"))->values(),
        ]);
    }

    public function document(Partner $partner): StreamedResponse
    {
        abort_unless($partner->kyc_document && Storage::disk('local')->exists($partner->kyc_document), 404);

        return Storage::disk('local')->response($partner->kyc_document, 'kyc-'.$partner->id.'.'.pathinfo($partner->kyc_document, PATHINFO_EXTENSION));
    }

    public function check(Partner $partner): RedirectResponse
    {
        $partner->kyc_validation_id ? $this->kyc->refresh($partner) : $this->kyc->startCheck($partner);

        return back()->with('success', 'Bank check: '.($partner->fresh()->kyc_note ?? 'started.'));
    }

    public function verify(Request $request, Partner $partner): RedirectResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $this->kyc->verify($partner, $request->user(), $d['note'] ?? null);

        return back()->with('success', "{$partner->name}'s KYC is verified.");
    }

    public function reject(Request $request, Partner $partner): RedirectResponse
    {
        $d = $request->validate(['note' => ['required', 'string', 'max:300']]);
        $this->kyc->reject($partner, $request->user(), $d['note']);

        return back()->with('success', "{$partner->name} will see what to correct.");
    }

    public function holdPartner(Request $request, Partner $partner): RedirectResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->payouts->holdPartner($partner, $d['reason'] ?? null, $request->user());

        return back()->with('success', ($d['reason'] ?? null) ? "{$partner->name}'s payouts are on hold." : "{$partner->name}'s payouts are released.");
    }

    public function createRun(): RedirectResponse
    {
        $run = $this->payouts->createRun(early: true);

        return back()->with('success', "Payout run {$run->month} ready for review.");
    }

    public function item(Request $request, PayoutItem $item): RedirectResponse
    {
        $d = $request->validate([
            'action' => ['required', 'in:hold,release,invoice,paid'], 'reason' => ['required_if:action,hold', 'nullable', 'string', 'max:300'],
            'invoice' => ['nullable', 'string', 'max:40'], 'utr' => ['required_if:action,paid', 'nullable', 'string', 'min:6', 'max:40'],
        ]);
        match ($d['action']) {
            'hold' => $this->payouts->hold($item, $d['reason']),
            'release' => $this->payouts->release($item),
            'invoice' => $item->update(['partner_invoice_no' => $d['invoice'] ?: null]),
            'paid' => $this->payouts->markPaid($item, $d['utr'], $d['invoice'] ?? null, $request->user()),
        };

        return back()->with('success', 'Saved.');
    }

    public function approve(Request $request, PayoutRun $run): RedirectResponse
    {
        $run = $this->payouts->approve($run, $request->user());

        return back()->with('success', $run->status === 'approved' ? "Run {$run->month} approved. Pay each partner, then type the UTR (or send through RazorpayX)." : 'First approval saved. A second HQ person needs to approve this run.');
    }

    public function payX(PayoutRun $run): RedirectResponse
    {
        $n = $this->payouts->payThroughRazorpayX($run);

        return back()->with('success', "{$n} payouts sent to RazorpayX. They show as paid when RazorpayX confirms.");
    }

    public function tds(string $quarter): StreamedResponse
    {
        abort_unless(preg_match('/^\d{4}-Q[1-4]$/', $quarter), 404);
        $rows = $this->payouts->tdsRows($quarter);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Partner', 'PAN', 'Section', 'Paid on', 'Commission (Rs)', 'TDS %', 'TDS (Rs)', 'GST paid (Rs)', 'Net paid (Rs)', 'UTR / reference', 'Partner GST invoice']);
            foreach ($rows as $r) {
                fputcsv($out, array_values($r));
            }
            fclose($out);
        }, "mva-partner-tds-{$quarter}.csv", ['Content-Type' => 'text/csv']);
    }

    public function settings(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'day' => ['required', 'integer', 'between:1,28'], 'min_inr' => ['required', 'integer', 'between:1,100000'],
            'second_approver_above_inr' => ['required', 'integer', 'between:0,100000000'], 'no_pan_tds_pct' => ['required', 'numeric', 'between:0,40'],
            'gst_pct' => ['required', 'integer', 'between:0,28'],
        ]);
        AppSetting::put('payouts.settings', $d + (array) AppSetting::get('payouts.settings', [])); // Sprint 26C: keeps the safety wait set in HQ → Security

        return back()->with('success', 'Payout settings saved. TDS rate and threshold are under Referrals and partners.');
    }
}
