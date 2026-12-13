<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\Learning\Planner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Planner rules: how the daily plan is built and how missed days are handled. */
class PlannerController extends Controller
{
    public function index(Planner $planner): Response
    {
        return Inertia::render('hq/planner/index', ['rules' => $planner->rules(), 'defaults' => Planner::DEFAULTS]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spread_days' => ['required', 'integer', 'between:1,7'],
            'max_overload_pct' => ['required', 'integer', 'between:100,200'],
            'horizon_days' => ['required', 'integer', 'between:7,42'],
            'lesson_minutes' => ['required', 'integer', 'between:5,60'],
            'practice_minutes' => ['required', 'integer', 'between:5,90'],
            'revise_minutes' => ['required', 'integer', 'between:5,60'],
            'revise_after_days' => ['required', 'integer', 'between:1,14'],
        ]);
        AppSetting::put('planner.rules', array_map('intval', $data));

        return back()->with('success', 'Planner rules saved. Plans use them from the next time a student opens the app.');
    }
}
