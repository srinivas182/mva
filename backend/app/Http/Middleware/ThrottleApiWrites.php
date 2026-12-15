<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint 15A: a baseline limit on every API write (120 a minute per signed-in user, or per IP),
 * under the tighter per-action limits. Reads are not limited here: offline sync and downloads
 * read a lot on a good connection.
 */
class ThrottleApiWrites
{
    public const PER_MINUTE = 120;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || str_starts_with($request->path(), 'api/v1/webhooks/')) {
            return $next($request);
        }
        $key = 'api-writes:'.($request->user()?->getAuthIdentifier() ?? $request->ip());
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return response()->json(['message' => 'Too many requests. Please wait a minute.'], 429, ['Retry-After' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
