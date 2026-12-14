<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\PartnerShare;
use App\Models\ReferralCode;
use App\Services\Billing\Referrals;
use App\Services\Partners\Partners;
use App\Services\Site\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Sprint 9B: the public side of partners: applying, the code link students open, and a parent's yes to sharing. */
class PartnerPublicController extends Controller
{
    public function apply(Request $request, Partners $partners): RedirectResponse
    {
        if ($request->filled('website')) {
            return back()->with('applied', true); // a bot filled the hidden field
        }
        $d = $request->validate([
            'organisation' => ['required', 'string', 'max:160'], 'kind' => ['required', Rule::in(array_keys(Partner::KINDS))],
            'contact_name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'regex:/^(\+91)?[6-9][0-9]{9}$/'],
            'email' => ['required', 'email', 'max:160'], 'state' => ['required', Rule::in(array_keys(config('billing.states')))],
            'city' => ['required', 'string', 'max:80'], 'students' => ['nullable', 'integer', 'between:1,1000000'], 'message' => ['nullable', 'string', 'max:1000'],
            'adult' => ['accepted'],
        ], ['phone.regex' => 'Enter a 10-digit Indian mobile number.', 'adult.accepted' => 'Partners must be 18 or older, or an organisation.']);
        $d['phone'] = '+91'.substr(preg_replace('/\D/', '', $d['phone']), -10);
        unset($d['adult']);
        $partners->apply($d, $request->ip());

        return redirect(url()->previous().'#apply')->with('applied', true);
    }

    /** /j/{code}: what a student sees from a partner's link or QR poster. */
    public function join(string $code): View
    {
        $rc = ReferralCode::query()->with('partner')->where('code', Referrals::normalise($code))->first();
        abort_unless($rc, 404);

        return view('partner.join', ['code' => $rc->code, 'from' => $rc->partner?->active ? $rc->partner->name : null] + app(Pages::class)->links());
    }

    public function share(PartnerShare $share): View
    {
        return view('partner.share', ['share' => $share->load('student', 'partner'), 'done' => $share->status !== 'waiting_parent', 'action' => request()->fullUrl()]);
    }

    public function answer(Request $request, PartnerShare $share, Partners $partners): RedirectResponse
    {
        $d = $request->validate(['answer' => ['required', Rule::in(['yes', 'no'])]]);
        $partners->parentAnswer($share, $d['answer'] === 'yes');

        return back();
    }
}
