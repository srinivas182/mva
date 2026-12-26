<?php

namespace App\Http\Middleware;

use App\Models\Student;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bearer token belongs to a student who may use the app. Suspended accounts are refused.
 * With "consented", learning endpoints also need consent to be complete.
 */
class EnsureStudent
{
    public function handle(Request $request, Closure $next, ?string $need = null): Response
    {
        $student = $request->user();
        if (! $student instanceof Student) {
            return response()->json(['message' => 'Sign in with your mobile number.'], 401);
        }
        if ($student->status === 'suspended') {
            return response()->json(['message' => 'This account is paused. Please contact MVA support.', 'code' => 'suspended'], 403);
        }
        if ($need === 'consented' && $student->consent_state !== 'granted') {
            return response()->json(['message' => 'Consent is needed first.', 'code' => 'consent_needed', 'next' => $student->nextStep()], 403);
        }
        if (! $student->last_seen_at || $student->last_seen_at->lt(now()->subMinutes(5)) || $student->retention_notice_at) {
            // Sprint 25C: coming back cancels a pending deletion for inactivity.
            $student->forceFill(['last_seen_at' => now(), 'retention_notice_at' => null])->saveQuietly();
        }

        return $next($request);
    }
}
