<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Ops\Issues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sprint 15A: crashes, errors, slow screens and failed offline items from the app. Works
 * before sign-in too (a crash can happen on the first screen); nothing personal is accepted.
 */
class ClientReportController extends Controller
{
    public function store(Request $request, Issues $issues): JsonResponse
    {
        $d = $request->validate([
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'app_version' => ['nullable', 'string', 'max:20'],
            'device' => ['nullable', 'string', 'max:20'], // low, mid, high (the app's device tier)
            'reports' => ['required', 'array', 'min:1', 'max:20'],
            'reports.*.kind' => ['required', Rule::in(['error', 'crash', 'slow', 'sync'])],
            'reports.*.message' => ['nullable', 'string', 'max:500'],
            'reports.*.stack' => ['nullable', 'string', 'max:4000'],
            'reports.*.screen' => ['nullable', 'string', 'max:80'],
            'reports.*.ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
        ]);
        $reports = array_map(fn ($r) => $r + ['device' => $d['device'] ?? null], $d['reports']);

        return response()->json(['received' => $issues->fromClient($reports, $d['platform'], $d['app_version'] ?? null)]);
    }
}
