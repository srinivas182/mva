<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Security\StaffSignIns;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The second step of signing in: a code from the authenticator app, or a recovery code. */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->pending($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge');
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $pending = $this->pending($request) ?? throw ValidationException::withMessages(['code' => 'Please sign in again.']);
        $d = $request->validate(['code' => ['nullable', 'string', 'max:10'], 'recovery_code' => ['nullable', 'string', 'max:20']]);
        $user = User::query()->find($pending['id']);
        if (! $user || ! $twoFactor->verify($user, $d['code'] ?? null, $d['recovery_code'] ?? null)) {
            AuditLog::record('user.two_factor_failed', $user, [], 'user', $user?->id);
            throw ValidationException::withMessages([($d['recovery_code'] ?? '') !== '' ? 'recovery_code' : 'code' => 'That code is not right. Check the app and try again.']);
        }
        $request->session()->forget('login.two_factor');
        Auth::guard('web')->login($user, (bool) $pending['remember']);
        $request->session()->regenerate();
        $request->session()->put('two_factor.passed', true);
        AuditLog::record('user.signed_in', $user, ['two_factor' => true], 'user', $user->id);
        app(StaffSignIns::class)->succeeded($user, $request); // Sprint 26A: new-device alert

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** A password check that is less than 10 minutes old. */
    private function pending(Request $request): ?array
    {
        $p = $request->session()->get('login.two_factor');

        return is_array($p) && now()->timestamp - (int) $p['at'] < 600 ? $p : null;
    }
}
