<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Two-step sign-in: set up with an authenticator app, recovery codes, turn off. */
class TwoFactorController extends Controller
{
    public function edit(Request $request, TwoFactor $twoFactor): Response
    {
        $user = $request->user();
        $setting = $user->two_factor_secret && ! TwoFactor::enabled($user);

        return Inertia::render('settings/two-factor', [
            'enabled' => TwoFactor::enabled($user),
            'required' => TwoFactor::required(),
            'setup' => $setting ? ['qr' => $twoFactor->qrSvg($user), 'secret' => $user->two_factor_secret] : null,
            'recovery_left' => count((array) $user->two_factor_recovery_codes),
            'codes' => $request->session()->get('two_factor.codes'),
        ]);
    }

    public function start(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        abort_if(TwoFactor::enabled($request->user()), 409);
        $twoFactor->start($request->user());

        return back();
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code'];
        $codes = $twoFactor->confirm($request->user(), $code) ?? throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and try the newest code.']);
        $request->session()->put('two_factor.passed', true);

        return back()->with('two_factor.codes', $codes)->with('success', 'Two-step sign-in is on. Keep your recovery codes somewhere safe.');
    }

    public function recoveryCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        abort_unless(TwoFactor::enabled($request->user()), 409);

        return back()->with('two_factor.codes', $twoFactor->newRecoveryCodes($request->user()))->with('success', 'New recovery codes made; the old ones no longer work.');
    }

    public function destroy(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $twoFactor->disable($request->user());

        return back()->with('success', TwoFactor::required() ? 'Turned off. Your account needs it, so set it up again to keep using HQ.' : 'Two-step sign-in is off.');
    }
}
