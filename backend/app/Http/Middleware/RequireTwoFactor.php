<?php

namespace App\Http\Middleware;

use App\Services\Security\Passkeys;
use App\Services\Security\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** HQ and expert pages: two-step sign-in must be set up (when required) before anything else. */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && TwoFactor::required() && ! TwoFactor::enabled($user) && ! Passkeys::has($user)) { // Sprint 26B: a passkey counts
            return redirect()->route('two-factor.edit')->with('error', 'Your account needs two-step sign-in. Set it up with an authenticator app to continue.');
        }

        return $next($request);
    }
}
