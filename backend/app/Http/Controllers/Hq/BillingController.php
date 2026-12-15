<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AccessCode;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Billing\Access;
use App\Services\Billing\Billing;
use App\Services\Billing\Codes;
use App\Services\Billing\Razorpay;
use App\Services\Billing\Webhooks;
use App\Services\Costs\UnitEconomics;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * HQ → Payments and packages (Sprint 7C): readiness, seller and GST details, the trial, the
 * package editor with live cost and margin per student per month, access codes, and payments
 * with invoices and refunds.
 */
class BillingController extends Controller
{
    /** Razorpay's subscription fee on top of the standard rate, in percent. */
    public const SUBSCRIPTION_FEE_PCT = 0.9;

    public function index(Access $access, Razorpay $razorpay, UnitEconomics $economics): Response
    {
        $settings = Billing::settings();
        $assumptions = $economics->assumptions();

        return Inertia::render('hq/billing/index', [
            'ready' => [
                'razorpay' => $razorpay->connected(), 'mode' => str_starts_with($razorpay->keyId(), 'rzp_live_') ? 'live' : ($razorpay->keyId() ? 'test' : null),
                'gstin' => Billing::gstinReady(), 'open' => $access->paymentsOpen(), 'enforced' => $access->enforced(),
                'webhook' => route('webhooks.razorpay'),
            ],
            'settings' => $settings,
            'states' => array_keys(config('billing.states')),
            'sac' => config('billing.sac'),
            'packages' => Package::query()->orderBy('sort')->orderBy('id')->get()->map(fn (Package $p) => $p->toArray() + [
                'economics' => $this->economics($economics, $assumptions, $p->perMonth(), $p->billing === 'monthly'),
                'students' => Subscription::query()->where('package_id', $p->id)->where('ends_at', '>', now())->distinct('student_id')->count('student_id'),
            ]),
            'target_margin_pct' => (float) $assumptions['target_margin_pct'],
            'batches' => AccessCode::query()->with('package:id,name')->selectRaw('batch, package_id, days, count(*) as codes, sum(uses) as used, sum(max_uses) as seats, max(expires_at) as expires_at, max(created_at) as made_at')
                ->groupBy('batch', 'package_id', 'days')->orderByDesc('made_at')->limit(50)->get()
                ->map(fn ($b) => ['batch' => $b->batch, 'package' => Package::query()->find($b->package_id)?->name, 'package_id' => $b->package_id, 'days' => (int) $b->days, 'codes' => (int) $b->codes, 'used' => (int) $b->used, 'seats' => (int) $b->seats, 'expires_at' => $b->expires_at]),
            'payments' => Payment::query()->with(['package:id,name', 'student:id,name,phone', 'invoice'])->whereIn('status', ['paid', 'refunded', 'failed'])->latest('id')->limit(50)->get()
                ->map(fn (Payment $p) => [
                    'id' => $p->id, 'student' => $p->student?->name, 'package' => $p->package?->name, 'amount' => $p->amount_paise / 100, 'status' => $p->status,
                    'method' => $p->method, 'at' => ($p->paid_at ?? $p->created_at)?->timezone('Asia/Kolkata')->format('d M Y, g:i a'), 'invoice' => $p->invoice?->number,
                    'invoice_url' => $p->invoice ? URL::temporarySignedRoute('invoices.pdf', now()->addHour(), ['invoice' => $p->invoice->id]) : null,
                ]),
            'totals' => [
                'month_inr' => Payment::query()->where('status', 'paid')->where('paid_at', '>=', now('Asia/Kolkata')->startOfMonth()->utc())->sum('amount_paise') / 100,
                'paying' => Subscription::query()->whereIn('source', ['payment', 'code'])->where('ends_at', '>', now())->distinct('student_id')->count('student_id'),
                'renewing' => Subscription::query()->where('renews', true)->where('status', 'active')->count(),
                'trial' => Subscription::query()->where('source', 'trial')->where('ends_at', '>', now())->count(),
            ],
        ]);
    }

    /** Per student per month: price, GST, gateway, running cost and what is left. */
    private function economics(UnitEconomics $economics, array $a, float $perMonth, bool $monthly): array
    {
        $r = $economics->calculate(array_merge($a, ['price_inr' => $perMonth, 'gateway_pct' => (float) $a['gateway_pct'] * 1.18 + ($monthly ? self::SUBSCRIPTION_FEE_PCT * 1.18 : 0)]));

        return ['price' => $r['price'], 'gst' => $r['gst'], 'gateway' => $r['gateway'], 'refunds' => $r['refunds'], 'cost' => $r['cost_total'], 'margin' => $r['margin'], 'margin_pct' => $r['margin_pct']];
    }

    /** Live preview while HQ edits a price. */
    public function preview(Request $request, UnitEconomics $economics): JsonResponse
    {
        $d = $request->validate(['price_inr' => ['required', 'integer', 'min:1', 'max:500000'], 'months' => ['required', 'integer', 'between:1,36'], 'billing' => ['required', Rule::in(array_keys(Package::BILLING))]]);

        return response()->json($this->economics($economics, $economics->assumptions(), $d['price_inr'] / ($d['billing'] === 'monthly' ? 1 : $d['months']), $d['billing'] === 'monthly'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'trial_days' => ['required', 'integer', 'between:0,60'],
            'enforce' => ['required', 'boolean'],
            'autopay' => ['required', 'boolean'],
            'yearly_only' => ['sometimes', 'boolean'],
            'bank' => ['nullable', 'string', 'max:600'],
            'invoice_prefix' => ['required', 'string', 'regex:/^[A-Z0-9]{2,8}$/'],
            'seller.legal_name' => ['required', 'string', 'max:160'],
            'seller.trade_name' => ['nullable', 'string', 'max:160'],
            'seller.address' => ['required', 'string', 'max:400'],
            'seller.gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'seller.state' => ['required', Rule::in(array_keys(config('billing.states')))],
            'seller.email' => ['nullable', 'email', 'max:160'],
        ], ['seller.gstin.regex' => 'That is not a valid GSTIN (15 characters, e.g. 29ABCDE1234F1Z5).']);
        if (! empty($d['seller']['gstin']) && substr($d['seller']['gstin'], 0, 2) !== config('billing.states')[$d['seller']['state']]) {
            return back()->withErrors(['seller.gstin' => 'The GSTIN starts with the state code '.substr($d['seller']['gstin'], 0, 2).', which does not match '.$d['seller']['state'].'.']);
        }
        Billing::save($d);

        return back()->with('success', 'Payment settings saved.');
    }

    public function savePackage(Request $request, ?Package $package = null): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'summary' => ['nullable', 'string', 'max:300'],
            'exams' => ['required', 'array', 'min:1'], 'exams.*' => [Rule::in(['neet', 'jee'])],
            'billing' => ['required', Rule::in(array_keys(Package::BILLING))],
            'months' => ['required', 'integer', 'between:1,36'],
            'price_inr' => ['required', 'integer', 'min:1', 'max:500000'],
            'was_inr' => ['nullable', 'integer', 'min:1', 'max:500000'],
            'active' => ['required', 'boolean'],
            'sort' => ['nullable', 'integer', 'between:0,999'],
        ]);
        $d['exams'] = array_values(array_unique($d['exams']));
        $d['months'] = $d['billing'] === 'monthly' ? 1 : $d['months'];
        $d['placeholder'] = false; // HQ has set this price on purpose
        if ($package) {
            $package->update($d);
        } else {
            Package::query()->create($d + ['slug' => Str::slug($d['name']).'-'.Str::lower(Str::random(4))]);
        }

        return back()->with('success', 'Package saved. Students see the new price straight away; people already paying keep theirs until they change plan.');
    }

    public function codes(Request $request, Codes $codes): JsonResponse
    {
        $d = $request->validate([
            'package_id' => ['required', 'exists:packages,id'], 'count' => ['required', 'integer', 'between:1,2000'], 'days' => ['required', 'integer', 'between:1,730'],
            'max_uses' => ['required', 'integer', 'between:1,10000'], 'batch' => ['required', 'string', 'max:80'], 'expires_on' => ['nullable', 'date', 'after:today'],
        ]);
        $made = $codes->generate(Package::query()->findOrFail($d['package_id']), $d['count'], $d['days'], $d['max_uses'], $d['batch'], isset($d['expires_on']) ? Carbon::parse($d['expires_on'])->endOfDay() : null, $request->user());

        return response()->json(['codes' => $made, 'batch' => $d['batch'], 'days' => $d['days'], 'file' => Str::slug($d['batch']).'-codes.csv']);
    }

    public function batchCsv(Request $request): StreamedResponse
    {
        $batch = (string) $request->query('batch', '');
        $rows = AccessCode::query()->where('batch', $batch)->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);

        return $this->csv(Str::slug($batch).'-codes.csv', $rows->pluck('code')->all(), $batch, (int) $rows->first()->days, $rows->pluck('uses', 'code')->all());
    }

    private function csv(string $name, array $codes, string $batch, int $days, array $uses = []): StreamedResponse
    {
        return response()->streamDownload(function () use ($codes, $batch, $days, $uses) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Batch', 'Days', 'Used']);
            foreach ($codes as $c) {
                fputcsv($out, [$c, $batch, $days, $uses[$c] ?? 0]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    public function refund(Payment $payment, Razorpay $razorpay, Webhooks $webhooks): RedirectResponse
    {
        abort_unless($payment->status === 'paid' && $payment->razorpay_payment_id, 422);
        try {
            $razorpay->refund($payment->razorpay_payment_id);
        } catch (Throwable $e) {
            return back()->with('error', 'Razorpay did not refund: '.$e->getMessage());
        }
        $webhooks->recordRefund($payment);

        return back()->with('success', 'Refunded. A credit note is issued and the time this payment bought is removed.');
    }
}
