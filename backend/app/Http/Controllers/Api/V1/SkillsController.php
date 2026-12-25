<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CollegeTarget;
use App\Services\Learning\Skills;
use App\Services\Learning\Tests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 17B: the student's own skill score, readiness, predicted range and dream-college goal. */
class SkillsController extends Controller
{
    public function index(Request $request, Skills $skills): JsonResponse
    {
        return response()->json($skills->overview($request->user()));
    }

    public function goal(Request $request, Tests $tests): JsonResponse
    {
        $data = $request->validate(['target_id' => ['nullable', 'integer']]);
        $student = $request->user();
        $target = null;
        if ($data['target_id'] ?? null) {
            $target = CollegeTarget::query()->where('active', true)->whereIn('exam_id', $tests->exams($student)->pluck('id'))->find($data['target_id']);
            abort_unless($target, 422, 'Choose one of the listed goals.');
        }
        $student->profile()->update(['college_target_id' => $target?->id]);

        return response()->json(['message' => $target ? 'Goal saved. Your readiness now shows how close you are.' : 'Goal removed.']);
    }
}
