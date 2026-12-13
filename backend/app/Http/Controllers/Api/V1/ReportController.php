<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Content\Reports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Report a problem" from the student app (Sprint 5E). */
class ReportController extends Controller
{
    public function store(Request $request, Reports $reports): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Reports::KINDS)],
            'id' => ['required', 'integer', 'min:1'],
            'scene_index' => ['nullable', 'integer', 'min:0', 'max:500'],
            'card' => ['nullable', 'integer', 'min:0', 'max:500'],
            'reason' => ['required', Rule::in(Reports::REASONS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $report = $reports->report($request->user(), $data['kind'], (int) $data['id'], array_filter($data, fn ($v, $k) => in_array($k, ['scene_index', 'card'], true) && $v !== null, ARRAY_FILTER_USE_BOTH), $data['reason'], $data['note'] ?? null);

        return response()->json(['id' => $report->id, 'message' => 'Thank you. Our team will check it, and we will tell you when it is fixed.']);
    }

    public function index(Request $request, Reports $reports): JsonResponse
    {
        $list = $reports->mine($request->user());
        $reports->markSeen($request->user());

        return response()->json(['reports' => $list]);
    }
}
