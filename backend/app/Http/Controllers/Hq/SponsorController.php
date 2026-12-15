<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\SeatOrder;
use App\Models\Sponsorship;
use App\Services\Partners\Sponsorships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 11: HQ → Sponsors. Sponsorships, payments to confirm, colleges looking for a sponsor. */
class SponsorController extends Controller
{
    public function __construct(private readonly Sponsorships $sponsorships) {}

    public function index(): Response
    {
        return Inertia::render('hq/sponsors', [
            'sponsorships' => Sponsorship::query()->with('sponsor', 'college', 'package', 'orders')->latest('id')->limit(300)->get()->map(fn (Sponsorship $s) => [
                'id' => $s->id, 'sponsor' => $s->sponsor->name, 'college' => $s->college?->name, 'request' => $s->college_request, 'course' => $s->package->name,
                'year' => $s->academic_year, 'status' => $s->status, 'est' => $s->est_students, 'waiting' => $this->sponsorships->waiting($s),
                'orders' => $s->orders->sortByDesc('id')->values()->map(fn (SeatOrder $o) => ['id' => $o->id, 'seats' => $o->seats, 'amount' => $o->amount_paise / 100, 'status' => $o->status]),
            ]),
            'colleges' => Partner::query()->where('kind', 'school')->orderByDesc('seeking_sponsor')->orderBy('name')->get()->map(fn (Partner $c) => [
                'id' => $c->id, 'name' => $c->name, 'district' => $c->district, 'state' => $c->state, 'government' => $c->is_government,
                'seeking' => $c->seeking_sponsor, 'strength' => $c->strength, 'active' => $c->active,
            ]),
        ]);
    }

    public function college(Request $request, Partner $partner): RedirectResponse
    {
        abort_unless($partner->kind === 'school', 404);
        $d = $request->validate(['is_government' => ['required', 'boolean'], 'seeking_sponsor' => ['required', 'boolean'],
            'strength' => ['nullable', 'integer', 'min:0', 'max:20000'], 'district' => ['nullable', 'string', 'max:80']]);
        $partner->update($d);

        return back()->with('success', "{$partner->name} updated.");
    }

    public function link(Request $request, Sponsorship $sponsorship): RedirectResponse
    {
        $d = $request->validate(['college_id' => ['required', 'integer']]);
        $college = Partner::query()->where('kind', 'school')->findOrFail($d['college_id']);
        $sp = $sponsorship->sponsor;
        $this->sponsorships->link($sponsorship, $college, ['name' => $sp->name, 'state' => $sp->state, 'phone' => $sp->phone], $request->user());

        return back()->with('success', "Linked to {$college->name}; the proforma is in {$sp->name}'s portal.");
    }

    public function cancel(Request $request, Sponsorship $sponsorship): RedirectResponse
    {
        abort_unless(in_array($sponsorship->status, ['requested', 'invoiced'], true), 409);
        SeatOrder::query()->where('sponsorship_id', $sponsorship->id)->where('status', 'awaiting_payment')->update(['status' => 'cancelled']);
        $sponsorship->update(['status' => 'cancelled']);

        return back()->with('success', 'Sponsorship cancelled.');
    }
}
