<?php

namespace App\Http\Middleware;

use App\Services\Partners\Partners;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sprint 9B: partner portal pages need a partner sign-in, and the partner terms accepted (by the owner). */
class EnsurePartner
{
    public function __construct(private readonly Partners $partners) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->can('partner'), 403);
        if (! $this->partners->termsAccepted($user->partner) && ! $request->routeIs('partner.terms*')) {
            return redirect()->route('partner.terms');
        }

        return $next($request);
    }
}
