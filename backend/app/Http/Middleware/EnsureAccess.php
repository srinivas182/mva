<?php

namespace App\Http\Middleware;

use App\Services\Billing\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lessons, practice, tests and Ask need the free trial, a paid plan or a code (Sprint 7C). */
class EnsureAccess
{
    public function __construct(private readonly Access $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $student = $request->user();
        if ($student && ! $this->access->allowed($student)) {
            return response()->json([
                'message' => 'Your free days are over. Choose a plan or enter a code to keep going. Your plan, notes and progress are all saved.',
                'code' => 'plan_needed',
            ], 402);
        }

        return $next($request);
    }
}
