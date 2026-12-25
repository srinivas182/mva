<?php

namespace App\Http\Controllers\Hq;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\PartnerLedger;
use App\Models\Referral;
use App\Models\SeatOrder;
use App\Services\Billing\Referrals;
use App\Services\Partners\Partners;
use App\Services\Partners\Seats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HQ → Referrals and partners (Sprint 8A): the student reward (free days, cashback or both),
 * partners and their commission (never above the margin floor), the ledger and payouts.
 */
class ReferralController extends Controller
{
    public function index(Referrals $referrals): Response
    {
        $max = $referrals->maxSharePct();

        return Inertia::render('hq/referrals/index', [
            'settings' => Referrals::settings(),
            'modes' => Referrals::MODES,
            'kinds' => Partner::KINDS,
            'max_pct' => $max,
            'counts' => [
                'joined' => Referral::query()->count(),
                'paid' => Referral::query()->whereIn('status', ['converted', 'rewarded'])->count(),
                'rewarded' => Referral::query()->where('status', 'rewarded')->count(),
                'days' => (int) Referral::query()->get()->sum(fn ($r) => $r->reward['days'] ?? 0),
                'cashback_inr' => (int) round(Referral::query()->get()->sum(fn ($r) => $r->reward['cashback_paise'] ?? 0) / 100),
            ],
            'applications' => PartnerApplication::query()->where('status', 'new')->orderBy('id')->get()->map(fn (PartnerApplication $a) => [
                'id' => $a->id, 'organisation' => $a->organisation, 'kind' => $a->kind, 'contact_name' => $a->contact_name, 'phone' => $a->phone,
                'email' => $a->email, 'place' => "{$a->city}, {$a->state}", 'students' => $a->students, 'message' => $a->message,
                'at' => $a->created_at->timezone('Asia/Kolkata')->format('d M Y'),
            ]),
            'link' => session('partner.link'),
            'seat_settings' => Seats::settings(),
            'seat_orders' => SeatOrder::query()->with('partner:id,name', 'package:id,name', 'invoice:id,seat_order_id,number')->where(fn ($q) => $q->where('status', 'awaiting_payment')->orWhere('created_at', '>=', now()->subDays(60)))
                ->latest('id')->limit(100)->get()->map(fn (SeatOrder $o) => [
                    'id' => $o->id, 'partner' => $o->partner->name, 'package' => $o->package->name, 'seats' => $o->seats, 'discount_pct' => $o->discount_pct,
                    'amount' => $o->amount_paise / 100, 'status' => $o->status, 'method' => $o->method, 'utr' => $o->utr, 'invoice' => $o->invoice?->number,
                    'at' => $o->created_at->timezone('Asia/Kolkata')->format('d M Y'), 'gstin' => $o->buyer['gstin'] ?? null,
                ]),
            'partners' => Partner::query()->with('code')->orderBy('name')->get()->map(fn (Partner $p) => [
                'id' => $p->id, 'name' => $p->name, 'kind' => $p->kind, 'contact_name' => $p->contact_name, 'phone' => $p->phone, 'email' => $p->email,
                'state' => $p->state, 'commission_pct' => $p->commission_pct, 'commission_months' => $p->commission_months, 'active' => $p->active, 'require_college_id' => (bool) $p->require_college_id,
                'code' => $referrals->codeForPartner($p)->code, 'over_floor' => $p->commission_pct > $max,
                'has_payout' => ! empty($p->payout), 'students' => Referral::query()->where('referral_code_id', $p->code?->id)->count(),
                'balance' => $referrals->balance($p),
                'people' => $p->users()->whereNotNull('role')->get()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role?->label()]),
                'terms' => $p->terms_accepted_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ]),
        ]);
    }

    public function settings(Request $request, Referrals $referrals): RedirectResponse
    {
        $d = $request->validate([
            'on' => ['required', 'boolean'], 'friend_days' => ['required', 'integer', 'between:0,60'], 'mode' => ['required', Rule::in(array_keys(Referrals::MODES))],
            'referrer_days' => ['required', 'integer', 'between:0,180'], 'cashback_inr' => ['required', 'integer', 'between:0,5000'],
            'monthly_cap' => ['required', 'integer', 'between:1,100'], 'hold_days' => ['required', 'integer', 'between:7,60'],
            'join_window_days' => ['required', 'integer', 'between:1,90'], 'tds_pct' => ['required', 'numeric', 'between:0,30'], 'tds_threshold_inr' => ['required', 'integer', 'between:0,1000000'],
        ]);
        AppSetting::put('referrals.settings', $d);
        $note = $d['mode'] !== 'days' ? ' Cashback is capped per friend at '.$referrals->maxSharePct().'% of the friend\'s first payment after GST, so the margin floor holds.' : '';

        return back()->with('success', 'Referral settings saved.'.$note);
    }

    public function savePartner(Request $request, Referrals $referrals, ?Partner $partner = null): RedirectResponse
    {
        $max = $referrals->maxSharePct();
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'kind' => ['required', Rule::in(array_keys(Partner::KINDS))],
            'contact_name' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:16'], 'email' => ['nullable', 'email', 'max:160'],
            'state' => ['nullable', Rule::in(array_keys(config('billing.states')))],
            'commission_pct' => ['required', 'numeric', 'min:0', 'max:'.$max], 'commission_months' => ['required', 'integer', 'between:1,36'], 'active' => ['required', 'boolean'],
            'require_college_id' => ['sometimes', 'boolean'],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'], 'upi' => ['nullable', 'string', 'max:80'],
            'bank_account' => ['nullable', 'string', 'max:30'], 'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
        ], ['commission_pct.max' => "That is above the margin floor: at most {$max}% keeps the target margin (Unit economics)."]);
        $payout = array_filter(['pan' => $d['pan'] ?? null, 'upi' => $d['upi'] ?? null, 'bank_account' => $d['bank_account'] ?? null, 'ifsc' => $d['ifsc'] ?? null]);
        $fields = collect($d)->except(['pan', 'upi', 'bank_account', 'ifsc'])->all();
        if ($partner) {
            $partner->update($fields + ($payout ? ['payout' => array_merge((array) $partner->payout, $payout)] : []));
        } else {
            $partner = Partner::query()->create($fields + ['payout' => $payout ?: null]);
        }
        $referrals->codeForPartner($partner);

        return back()->with('success', "Saved. {$partner->name}'s code is {$partner->fresh('code')->code->code}.");
    }

    /** Sprint 9B: approve a website application; the owner gets a one-time set-password link. */
    public function approve(Request $request, PartnerApplication $application, Partners $partners, Referrals $referrals): RedirectResponse
    {
        $max = $referrals->maxSharePct();
        $d = $request->validate([
            'commission_pct' => ['required', 'numeric', 'min:0', 'max:'.$max], 'commission_months' => ['required', 'integer', 'between:1,36'],
        ], ['commission_pct.max' => "That is above the margin floor: at most {$max}% keeps the target margin (Unit economics)."]);
        $r = $partners->approve($application, (float) $d['commission_pct'], (int) $d['commission_months'], $request->user());

        return back()->with('partner.link', ['name' => $application->contact_name, 'url' => $r['link'], 'partner' => $r['partner']->name])
            ->with('success', "{$r['partner']->name} approved. Send {$application->contact_name} the link below to set a password.");
    }

    public function decline(Request $request, PartnerApplication $application, Partners $partners): RedirectResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $partners->decline($application, $d['note'] ?? null, $request->user());

        return back()->with('success', 'Application declined.');
    }

    /** Sprint 9B: a sign-in for a partner HQ added by hand (owner), or a fresh link for someone who lost theirs. */
    public function owner(Request $request, Partner $partner, Partners $partners): RedirectResponse
    {
        $existing = $partner->users()->where('role', PortalRole::PartnerOwner->value)->first();
        if ($existing) {
            return back()->with('partner.link', ['name' => $existing->name, 'url' => $partners->link($existing), 'partner' => $partner->name]);
        }
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:160']]);
        $owner = $partners->person($partner, $d['name'], $d['email'], PortalRole::PartnerOwner);

        return back()->with('partner.link', ['name' => $owner->name, 'url' => $partners->link($owner), 'partner' => $partner->name]);
    }

    /** Sprint 9C: the bank transfer for a seat order arrived. */
    public function seatsPaid(Request $request, SeatOrder $order, Seats $seats): RedirectResponse
    {
        $d = $request->validate(['utr' => ['required', 'string', 'min:6', 'max:40']]);
        $seats->markPaid($order, $d['utr'], null, $request->user());

        return back()->with('success', "Order {$order->id} marked paid: {$order->seats} seats are in {$order->partner->name}'s portal and the tax invoice is issued.");
    }

    public function seatsCancel(Request $request, SeatOrder $order, Seats $seats): RedirectResponse
    {
        $seats->cancel($order, $request->user());

        return back()->with('success', "Order {$order->id} cancelled.");
    }

    public function seatSettings(Request $request, Referrals $referrals): RedirectResponse
    {
        $max = $referrals->maxSharePct();
        $d = $request->validate([
            'tiers' => ['required', 'array', 'min:1', 'max:6'], 'tiers.*.0' => ['required', 'integer', 'between:1,100000'], 'tiers.*.1' => ['required', 'numeric', 'min:0', 'max:'.$max],
            'min_seats' => ['required', 'integer', 'between:1,1000'], 'expiry_months' => ['required', 'integer', 'between:1,36'], 'takeback_days' => ['required', 'integer', 'between:7,180'],
        ], ['tiers.*.1.max' => "A discount above {$max}% would go below the margin floor (Unit economics)."]);
        AppSetting::put('seats.settings', array_merge(Seats::settings(), $d));

        return back()->with('success', 'Seat settings saved.');
    }

    public function payout(Request $request, Partner $partner, Referrals $referrals): RedirectResponse
    {
        $d = $request->validate(['amount_inr' => ['required', 'numeric', 'min:1'], 'reference' => ['required', 'string', 'max:80']]);
        $r = $referrals->payout($partner, (int) round($d['amount_inr'] * 100), $d['reference'], $request->user()->id);

        return back()->with('success', 'Payout recorded: ₹'.number_format($r['paid'] / 100, 2).($r['tds'] ? ' paid, ₹'.number_format($r['tds'] / 100, 2).' TDS held.' : ' paid.'));
    }

    public function statement(Partner $partner): StreamedResponse
    {
        $rows = PartnerLedger::query()->where('partner_id', $partner->id)->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Kind', 'Amount (Rs)', 'Available from', 'Reference', 'Note']);
            foreach ($rows as $l) {
                fputcsv($out, [$l->created_at?->timezone('Asia/Kolkata')->format('Y-m-d'), $l->kind, number_format($l->amount_paise / 100, 2, '.', ''), $l->available_at?->timezone('Asia/Kolkata')->format('Y-m-d'), $l->reference, $l->note]);
            }
            fclose($out);
        }, Str::slug($partner->name).'-statement.csv', ['Content-Type' => 'text/csv']);
    }
}
