<?php

namespace App\Http\Middleware;

use App\Services\Languages\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API responses (Sprint 8C): never sniffed, never cached when personal, never send a referrer. */
class ApiHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Sprint 24A: server-made text comes back in the app's language (English when a string is missing).
        if ($lang = Languages::fromHeader($request->header('Accept-Language'))) {
            app()->setLocale($lang);
        }
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        if ($request->bearerToken() && ! $response->headers->has('Cache-Control')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
