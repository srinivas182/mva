<?php

namespace App\Http\Middleware;

use App\Services\Integrations\Catalogue;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks an action whose required integration is missing (ADR 0005), with a clear message. */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if ($reason = Catalogue::blockedReason($feature)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $reason, 'code' => 'feature_locked'], 423);
            }

            return back()->with('error', $reason);
        }

        return $next($request);
    }
}
