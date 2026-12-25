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
            // Sprint 13D: a 3D report carries the student's view and a small picture of it.
            'view' => ['nullable', 'array'],
            'view.camera' => ['required_with:view', 'array', 'size:3'],
            'view.camera.*' => ['numeric'],
            'view.target' => ['required_with:view', 'array', 'size:3'],
            'view.target.*' => ['numeric'],
            'view.t' => ['nullable', 'numeric', 'min:0', 'max:3600'],
            'snapshot' => ['nullable', 'string', 'max:420000'],
        ]);
        $detail = array_filter($data, fn ($v, $k) => in_array($k, ['scene_index', 'card', 'view'], true) && $v !== null, ARRAY_FILTER_USE_BOTH);
        $report = $reports->report($request->user(), $data['kind'], (int) $data['id'], $detail, $data['reason'], $data['note'] ?? null);
        if (! empty($data['snapshot']) && in_array($data['kind'], ['scene', 'model'], true)) {
            $reports->attachSnapshot($report, $data['snapshot']);
        }

        return response()->json(['id' => $report->id, 'message' => 'Thank you. Our team will check it, and we will tell you when it is fixed.']);
    }

    /** Sprint 17A: an expert learner marks an item as checked. */
    public function looksRight(Request $request, Reports $reports): JsonResponse
    {
        abort_unless($request->user()->expert_reviewer, 403, 'Only expert reviewers can mark content as checked.');
        $data = $request->validate([
            'kind' => ['required', Rule::in(Reports::KINDS)],
            'id' => ['required', 'integer', 'min:1'],
            'scene_index' => ['nullable', 'integer', 'min:0', 'max:500'],
            'card' => ['nullable', 'integer', 'min:0', 'max:500'],
        ]);
        $detail = array_filter(['scene_index' => $data['scene_index'] ?? null, 'card' => $data['card'] ?? null], fn ($v) => $v !== null);
        $reports->looksRight($request->user(), $data['kind'], (int) $data['id'], $detail);

        return response()->json(['message' => 'Marked as checked. Thank you.']);
    }

    public function index(Request $request, Reports $reports): JsonResponse
    {
        $list = $reports->mine($request->user());
        $reports->markSeen($request->user());

        return response()->json(['reports' => $list]);
    }
}
