<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PlanTask;
use App\Services\Learning\Planner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The student's daily plan: today, the week ahead, and marking a task done. */
class PlanController extends Controller
{
    public function today(Request $request, Planner $planner): JsonResponse
    {
        return response()->json($planner->day($request->user()));
    }

    public function week(Request $request, Planner $planner): JsonResponse
    {
        $planner->day($request->user()); // moves missed work and fills the horizon first

        return response()->json(['days' => $planner->upcoming($request->user())]);
    }

    public function chapters(Request $request, Planner $planner): JsonResponse
    {
        return response()->json(['subjects' => $planner->chapters($request->user())]);
    }

    public function done(Request $request, PlanTask $task, Planner $planner): JsonResponse
    {
        abort_unless($task->student_id === $request->user()->id, 404);
        $planner->complete($task);

        return response()->json($planner->day($request->user()));
    }
}
