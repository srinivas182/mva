<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Package;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Services\Billing\Billing;
use App\Services\Billing\Invoices;
use App\Services\Partners\Seats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 9C: seats in the partner portal. Everyone can give seats; only the owner buys and sees money. */
class SeatController extends Controller
{
    public function __construct(private readonly Seats $seats) {}

    public function index(Request $request): Response
    {
        $p = $request->user()->partner;
        $money = $request->user()->can('partner-money');
        $s = Seats::settings();

        return Inertia::render('partner/seats', [
            'counts' => $this->seats->counts($p),
            'seats' => Seat::query()->where('partner_id', $p->id)->whereNull('sponsorship_id')->whereIn('status', ['assigned', 'used'])->with('student:id,name')->orderByDesc('assigned_at')->limit(500)->get()
                ->map(fn (Seat $x) => [
                    'id' => $x->id, 'code' => $x->code, 'status' => $x->status, 'phone' => $x->phone ? '••••'.substr($x->phone, -4) : null, 'label' => $x->label,
                    'given' => $x->assigned_at?->timezone('Asia/Kolkata')->format('d M Y'), 'used' => $x->used_at?->timezone('Asia/Kolkata')->format('d M Y'),
                    'student' => $x->student?->name, 'can_take_back' => $x->status === 'assigned' && ($x->assigned_at?->diffInHours(now()) <= 24 || $x->assigned_at?->diffInDays(now()) >= $s['takeback_days']),
                ]),
            'orders' => $money ? SeatOrder::query()->where('partner_id', $p->id)->whereNull('sponsorship_id')->with('package:id,name', 'invoice:id,seat_order_id,number')->latest('id')->get()->map(fn (SeatOrder $o) => [
                'id' => $o->id, 'package' => $o->package->name, 'seats' => $o->seats, 'discount_pct' => $o->discount_pct, 'amount' => $o->amount_paise / 100,
                'status' => $o->status, 'method' => $o->method, 'pay_url' => $o->status === 'awaiting_payment' ? $o->razorpay_link_url : null,
                'at' => $o->created_at->timezone('Asia/Kolkata')->format('d M Y'), 'expires' => $o->expires_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'invoice' => $o->invoice?->number,
            ]) : null,
            'packages' => $money ? $this->seats->packages()->map(fn (Package $k) => ['id' => $k->id, 'name' => $k->name, 'price' => $k->price_inr, 'months' => $k->months]) : null,
            'tiers' => $s['tiers'], 'min_seats' => $s['min_seats'], 'max_pct' => $money ? $this->seats->discountFor(PHP_INT_MAX) : null,
            'takeback_days' => $s['takeback_days'], 'expiry_months' => $s['expiry_months'],
            'buyer' => ['name' => $p->name, 'state' => $p->state, 'gstin' => '', 'address' => ''],
            'states' => array_keys(config('billing.states')),
            'batches' => Batch::query()->where('partner_id', $p->id)->where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        $d = $request->validate(['package_id' => ['required', 'integer'], 'seats' => ['required', 'integer', 'min:1', 'max:100000']]);

        return response()->json($this->seats->quote(Package::query()->findOrFail($d['package_id']), (int) $d['seats']));
    }

    public function order(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'package_id' => ['required', 'integer'], 'seats' => ['required', 'integer'], 'method' => ['required', Rule::in(['bank', 'razorpay'])],
            'buyer.name' => ['required', 'string', 'max:160'], 'buyer.address' => ['required', 'string', 'max:300'],
            'buyer.state' => ['required', Rule::in(array_keys(config('billing.states')))],
            'buyer.gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
        ], ['buyer.gstin.regex' => 'That is not a valid GSTIN (15 characters).']);
        $p = $request->user()->partner;
        $order = $this->seats->order($p, Package::query()->findOrFail($d['package_id']), (int) $d['seats'], $d['method'], $d['buyer'] + ['phone' => $p->phone], $request->user());
        if ($order->method === 'razorpay' && $order->razorpay_link_url) {
            return redirect()->away($order->razorpay_link_url);
        }

        return back()->with('success', "Order {$order->id} placed. Pay by bank transfer using the proforma invoice; your seats appear as soon as we confirm the money.");
    }

    public function proforma(Request $request, SeatOrder $order): View
    {
        abort_unless($order->partner_id === $request->user()->partner_id, 404);

        return view('partner.proforma', ['o' => $order->load('package', 'partner'), 'seller' => Billing::settings()['seller'], 'bank' => Billing::settings()['bank']]);
    }

    public function invoice(Request $request, SeatOrder $order, Invoices $invoices): HttpResponse
    {
        abort_unless($order->partner_id === $request->user()->partner_id && $order->invoice, 404);
        $name = str_replace('/', '-', $order->invoice->number).'.pdf';

        return response($invoices->pdf($order->invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$name}\""]);
    }

    public function assign(Request $request): RedirectResponse
    {
        $d = $request->validate(['lines' => ['required', 'string', 'max:20000'], 'batch_id' => ['nullable', 'integer']]);
        $batchId = $this->batchId($request, $d['batch_id'] ?? null);
        $people = collect(preg_split('/\r?\n/', $d['lines']))->map(fn ($l) => trim($l))->filter()->take(500)->map(function ($l) {
            [$phone, $label] = array_pad(array_map('trim', preg_split('/[,\t;]/', $l, 2)), 2, null);

            return ['phone' => $phone, 'label' => $label ? mb_substr($label, 0, 80) : null];
        })->values()->all();
        $r = $this->seats->assign($request->user()->partner, $people, $batchId);
        $msg = "{$r['given']} ".($r['given'] === 1 ? 'seat' : 'seats').' given; each student gets the code by WhatsApp or SMS.';

        return back()->with('success', $msg.($r['skipped'] ? ' Not given: '.implode('; ', array_slice($r['skipped'], 0, 10)).(count($r['skipped']) > 10 ? '…' : '') : ''));
    }

    public function print(Request $request): View
    {
        $d = $request->validate(['count' => ['required', 'integer', 'between:1,200'], 'batch_id' => ['nullable', 'integer']]);
        $codes = $this->seats->print($request->user()->partner, (int) $d['count'], $this->batchId($request, $d['batch_id'] ?? null));
        abort_if($codes->isEmpty(), 422, 'No unused seats left to print.');

        return view('partner.seat-cards', ['codes' => $codes, 'partner' => $request->user()->partner->name]);
    }

    /** Sprint 10A: seats can be given for a batch; the student is then invited to it (and still agrees). */
    private function batchId(Request $request, ?int $id): ?int
    {
        return $id ? (Batch::query()->where('partner_id', $request->user()->partner_id)->whereKey($id)->value('id') ?? abort(422)) : null;
    }

    public function takeBack(Request $request, Seat $seat): RedirectResponse
    {
        abort_unless($seat->partner_id === $request->user()->partner_id, 404);
        $this->seats->takeBack($seat);

        return back()->with('success', 'Seat taken back. You can give it to someone else.');
    }
}
