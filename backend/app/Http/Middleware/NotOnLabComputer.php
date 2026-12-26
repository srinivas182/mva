<?php

namespace App\Http\Middleware;

use App\Models\Student;
use App\Services\Identity\SharedDevices;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sprint 23F: wellbeing, Saathi and counselling stay private: never opened on a college lab computer. */
class NotOnLabComputer
{
    public function handle(Request $request, Closure $next): Response
    {
        $student = $request->user();
        if ($student instanceof Student && SharedDevices::mode($student) === 'lab') {
            return response()->json(['message' => __('shared.own_phone'), 'code' => 'lab_private'], 403);
        }

        return $next($request);
    }
}
