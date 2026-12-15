<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Exams\ExamChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 14D: the countdown to the real exam and the HQ-approved exam-day checklist. */
class ExamChecklistController extends Controller
{
    public function show(Request $request, ExamChecklist $checklist): JsonResponse
    {
        return response()->json($checklist->forStudent($request->user()));
    }

    public function tick(Request $request, ExamChecklist $checklist): JsonResponse
    {
        $d = $request->validate([
            'exam' => ['required', 'string', 'max:30'],
            'item' => ['required', 'string', 'max:40'],
            'ticked' => ['required', 'boolean'],
        ]);
        $checklist->tick($request->user(), $d['exam'], $d['item'], (bool) $d['ticked']);

        return response()->json($checklist->forStudent($request->user()));
    }
}
