<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PlanTask;
use App\Models\WellbeingCheckin;
use App\Services\Learning\Planner;
use App\Services\Wellbeing\Wellbeing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The student's daily plan: today, the week ahead, and marking a task done. */
class PlanController extends Controller
{
    public function today(Request $request, Planner $planner, Wellbeing $wellbeing): JsonResponse
    {
        $day = $planner->day($request->user());
        if (Wellbeing::on()) { // Sprint 12A: a warm word when a day or week went down, and lighter days
            $wellbeing->evaluate($request->user());
            $day['light'] = $wellbeing->isLight($request->user());
            $day['encouragement'] = $wellbeing->latest($request->user());
            $day['checked_in'] = WellbeingCheckin::query()->where('student_id', $request->user()->id)->whereDate('day', Wellbeing::today()->toDateString())->exists();
        }

        return response()->json($day);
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
