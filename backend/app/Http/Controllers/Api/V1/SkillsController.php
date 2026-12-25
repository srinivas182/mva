<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CollegeTarget;
use App\Services\Learning\Habit;
use App\Services\Learning\ImprovementPromise;
use App\Services\Learning\Skills;
use App\Services\Learning\Tests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sprint 17B: the student's own skill score, readiness, predicted range and dream-college goal. */
class SkillsController extends Controller
{
    public function index(Request $request, Skills $skills): JsonResponse
    {
        return response()->json($skills->overview($request->user()));
    }

    /** Sprint 18D: the improvement promise — progress, and the claim when it is due. */
    public function promise(Request $request, ImprovementPromise $promise): JsonResponse
    {
        return response()->json($promise->status($request->user()));
    }

    public function claimPromise(Request $request, ImprovementPromise $promise): JsonResponse
    {
        $claim = $promise->claim($request->user());
        abort_unless($claim, 422, __('skills.promise.not_due'));

        return response()->json(['ok' => true, 'message' => __('skills.promise.granted'), 'claim' => $claim->only(['id', 'review_status', 'created_at'])]);
    }

    /** Sprint 17D: the daily goal and the forgiving streak. */
    public function habit(Request $request, Habit $habit): JsonResponse
    {
        return response()->json($habit->summary($request->user()));
    }

    public function dailyGoal(Request $request, Habit $habit): JsonResponse
    {
        $d = $request->validate(['goal' => ['required', 'integer', Rule::in(Habit::GOALS)]]);
        $request->user()->profile()->update(['daily_goal' => $d['goal']]);

        return response()->json($habit->summary($request->user()->fresh()));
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
