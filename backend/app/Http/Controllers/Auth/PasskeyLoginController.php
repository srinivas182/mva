<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Security\Passkeys;
use App\Services\Security\StaffSignIns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Sprint 26B: "Sign in with a passkey" on the staff sign-in page. */
class PasskeyLoginController extends Controller
{
    public function options(Request $request, Passkeys $passkeys): JsonResponse
    {
        return response()->json($passkeys->loginOptions($request));
    }

    public function store(Request $request, Passkeys $passkeys, StaffSignIns $signIns): JsonResponse
    {
        $d = $request->validate([
            'id' => ['required', 'string', 'max:700'],
            'clientDataJSON' => ['required', 'string', 'max:4000'],
            'authenticatorData' => ['required', 'string', 'max:4000'],
            'signature' => ['required', 'string', 'max:1000'],
        ]);
        $user = $passkeys->login($request, $d);
        if ($signIns->locked((string) $user->email)) {
            throw ValidationException::withMessages(['passkey' => 'This account is locked for a few minutes after wrong passwords. Please try again shortly.']);
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('two_factor.passed', true); // device plus fingerprint, face or PIN
        AuditLog::record('user.signed_in', $user, ['passkey' => true], 'user', $user->id);
        $signIns->succeeded($user, $request);

        return response()->json(['redirect' => redirect()->intended(route('dashboard', absolute: false))->getTargetUrl()]);
    }
}
