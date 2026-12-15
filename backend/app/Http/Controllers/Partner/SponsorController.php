<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\CollegeStudent;
use App\Models\Package;
use App\Models\Partner;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Sponsorship;
use App\Services\Billing\Billing;
use App\Services\Partners\Impact;
use App\Services\Partners\Seats;
use App\Services\Partners\Sponsorships;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sprint 11A/B: the sponsor's home: colleges sponsored, payments, and starting a new sponsorship. */
class SponsorController extends Controller
{
    public function __construct(private readonly Sponsorships $sponsorships, private readonly Impact $impact) {}

    private function sponsor(Request $request): Partner
    {
        $p = $request->user()->partner;
        abort_unless($p?->isSponsor(), 404);

        return $p;
    }

    public function index(Request $request): Response
    {
        $p = $this->sponsor($request);
        $money = $request->user()->can('partner-money');
        $list = Sponsorship::query()->with('college', 'package', 'orders.invoice')->where('sponsor_id', $p->id)->latest('id')->get();

        return Inertia::render('partner/sponsor', [
            'sponsor' => ['name' => $p->name],
            'impact' => $this->impact->forSponsor($p),
            'thanks' => Sponsorships::thanksFor($p), // Sprint 11E
            'sponsorships' => $list->map(fn (Sponsorship $s) => [
                'id' => $s->id, 'college' => $s->college?->name ?? $s->college_request, 'linked' => (bool) $s->college_id,
                'government' => (bool) $s->college?->is_government, 'course' => $s->package->name, 'year' => $s->academic_year, 'status' => $s->status,
                'from' => $s->starts_on->format('d M Y'), 'to' => $s->ends_on->format('d M Y'), 'est' => $s->est_students,
                'seats' => (int) $s->orders->where('status', 'paid')->sum('seats'), 'covered' => $this->covered($s), 'waiting' => $this->sponsorships->waiting($s),
                'orders' => $money ? $s->orders->sortByDesc('id')->values()->map(fn (SeatOrder $o) => ['id' => $o->id, 'seats' => $o->seats, 'amount' => $o->amount_paise / 100,
                    'discount_pct' => $o->discount_pct, 'status' => $o->status, 'invoice' => $o->invoice?->number, 'at' => $o->created_at->timezone('Asia/Kolkata')->format('d M Y')]) : [],
                'can_top_up' => $money && in_array($s->status, ['invoiced', 'active'], true) && $this->sponsorships->waiting($s) > 0 && ! $s->orders->contains('status', 'awaiting_payment'),
            ]),
            'money' => $money,
            'packages' => $this->sponsorships->packages()->map(fn (Package $k) => ['id' => $k->id, 'name' => $k->name, 'price' => $k->price_inr]),
            'colleges' => $this->sponsorships->colleges()->map(fn (Partner $c) => ['id' => $c->id, 'name' => $c->name, 'district' => $c->district ?? $c->city, 'state' => $c->state,
                'government' => $c->is_government, 'seeking' => $c->seeking_sponsor, 'strength' => $c->strength])->values(),
            'years' => Sponsorships::years(),
            'tiers' => Seats::settings()['tiers'], 'min_seats' => Seats::settings()['min_seats'],
            'buyer' => ['name' => $p->name, 'state' => $p->state, 'gstin' => '', 'address' => ''],
            'states' => array_keys(config('billing.states')),
        ]);
    }

    private function covered(Sponsorship $s): int
    {
        return $s->college_id ? CollegeStudent::query()->where('partner_id', $s->college_id)->where('status', 'confirmed')->whereNotNull('seat_id')
            ->whereIn('seat_id', Seat::query()->where('sponsorship_id', $s->id)->select('id'))->count() : 0;
    }

    public function store(Request $request): RedirectResponse
    {
        $p = $this->sponsor($request);
        abort_unless($request->user()->can('partner-money'), 403);
        $s = Seats::settings();
        $d = $request->validate([
            'package_id' => ['required', 'integer'], 'academic_year' => ['required', Rule::in(Sponsorships::years())],
            'college_id' => ['nullable', 'integer'], 'college_request' => ['nullable', 'string', 'max:300'],
            'est_students' => ['required', 'integer', 'min:'.$s['min_seats'], 'max:'.$s['max_seats']],
            'buyer.name' => ['required', 'string', 'max:160'], 'buyer.state' => ['required', Rule::in(array_keys(config('billing.states')))],
            'buyer.gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'], 'buyer.address' => ['nullable', 'string', 'max:300'],
        ]);
        $d['buyer'] = array_merge($d['buyer'], ['phone' => $p->phone]);
        $sp = $this->sponsorships->request($p, $d, $request->user());

        return back()->with('success', $sp->status === 'invoiced'
            ? 'Thank you. Your proforma invoice is ready below. Students start as soon as the payment arrives.'
            : 'Thank you. We will bring this college onto MVA and send your proforma invoice.');
    }

    public function topUp(Request $request, Sponsorship $sponsorship): RedirectResponse
    {
        $p = $this->sponsor($request);
        abort_unless($sponsorship->sponsor_id === $p->id && $request->user()->can('partner-money'), 404);
        $o = $this->sponsorships->topUp($sponsorship, ['name' => $p->name, 'state' => $p->state, 'phone' => $p->phone], $request->user());

        return back()->with('success', "Proforma ready for {$o->seats} more students.");
    }

    // ---- Sprint 11C: CSR reports for one sponsorship ----

    private function own(Request $request, Sponsorship $s): Sponsorship
    {
        abort_unless($s->sponsor_id === $this->sponsor($request)->id && in_array($s->status, ['active', 'ended'], true), 404);

        return $s->load('sponsor', 'college', 'package', 'orders.invoice');
    }

    private function data(Sponsorship $s, bool $certificate): array
    {
        $orders = $s->orders->where('status', 'paid')->values();
        $seats = (int) $orders->sum('seats');
        $used = Seat::query()->where('sponsorship_id', $s->id)->where('status', 'used')->count();
        $received = $orders->sum('amount_paise') / 100;

        return [
            's' => $s, 'certificate' => $certificate, 'orders' => $orders, 'seats' => $seats, 'used' => $used, 'received' => $received,
            'utilised' => $seats ? round($received / $seats * $used, 2) : 0,
            'confirmed' => CollegeStudent::query()->where('partner_id', $s->college_id)->where('status', 'confirmed')->count(),
            'figures' => $this->impact->forSponsorship($s), 'monthly' => $certificate ? [] : $this->impact->monthly($s),
            'min' => Impact::MIN_GROUP, 'seller' => Billing::settings()['seller'],
        ];
    }

    public function report(Request $request, Sponsorship $sponsorship): \Illuminate\Http\Response
    {
        $s = $this->own($request, $sponsorship);

        return Pdf::loadView('sponsor.report', $this->data($s, false))->setPaper('a4')
            ->download("MVA-impact-{$s->academic_year}-SP{$s->id}.pdf");
    }

    public function certificate(Request $request, Sponsorship $sponsorship): \Illuminate\Http\Response
    {
        $s = $this->own($request, $sponsorship);
        abort_unless($request->user()->can('partner-money'), 403);

        return Pdf::loadView('sponsor.report', $this->data($s, true))->setPaper('a4')
            ->download("MVA-utilisation-{$s->academic_year}-SP{$s->id}.pdf");
    }

    public function csv(Request $request, Sponsorship $sponsorship): StreamedResponse
    {
        $s = $this->own($request, $sponsorship);
        $rows = $this->impact->monthly($s);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Month', 'Students', 'Shown', 'Active in last 7 days', 'Study days a week', 'Hours', 'Questions', 'Right %', 'Tests']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['month'], $r['students'], $r['shown'] ? 'yes' : 'fewer than '.Impact::MIN_GROUP,
                    $r['active_week'] ?? '', $r['study_days_per_week'] ?? '', $r['hours'] ?? '', $r['questions'] ?? '', $r['right_pct'] ?? '', $r['tests'] ?? '']);
            }
            fclose($out);
        }, "MVA-impact-{$s->academic_year}-SP{$s->id}.csv", ['Content-Type' => 'text/csv']);
    }
}
