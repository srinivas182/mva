<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every web page (Sprint 8C). The Content Security Policy only lets scripts run
 * from MVA itself (each inline script carries a one-time nonce) and Razorpay's checkout; pages cannot
 * be framed by other sites; the browser never guesses file types; HTTPS is pinned once served over it.
 */
class SecurityHeaders
{
    /** Video players HQ previews lessons in (Sprint 2 providers). */
    private const FRAMES = ['https://challenges.cloudflare.com', 'https://api.razorpay.com', 'https://checkout.razorpay.com', 'https://iframe.mediadelivery.net', 'https://player.vdocipher.com'];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $dev = app()->environment('local') && Vite::isRunningHot() ? ' '.rtrim((string) @file_get_contents(public_path('hot')), "/ \n") : '';
        $devWs = $dev !== '' ? ' '.preg_replace('#^http#', 'ws', trim($dev)) : '';
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'wasm-unsafe-eval' https://checkout.razorpay.com https://challenges.cloudflare.com{$dev}", // WebAssembly only (3D model decoders); eval stays blocked
            "style-src 'self' 'unsafe-inline'{$dev}", // React and the site set inline styles; no script runs from them
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "media-src 'self' blob: https:",
            "connect-src 'self' https://api.razorpay.com https://lumberjack.razorpay.com{$dev}{$devWs}",
            'frame-src '.implode(' ', ["'self'", ...self::FRAMES]),
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' https://api.razorpay.com",
            "frame-ancestors 'self'",
        ]);

        $headers = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self "https://api.razorpay.com" "https://checkout.razorpay.com")',
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($headers as $k => $v) {
            if (! $response->headers->has($k)) {
                $response->headers->set($k, $v);
            }
        }

        return $response;
    }
}
