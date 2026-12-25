<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\Learning\Mistakes;
use App\Services\Learning\Planner;
use App\Services\Learning\Practice;
use App\Support\Levels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Planner rules: how the daily plan is built, how missed days are handled, and how practice runs. */
class PlannerController extends Controller
{
    public function index(Planner $planner, Practice $practice, Mistakes $mistakes): Response
    {
        return Inertia::render('hq/planner/index', [
            'rules' => $planner->rules(), 'defaults' => Planner::DEFAULTS,
            'practice' => $practice->rules() + ['return_days' => implode(', ', $mistakes->rules()['return_days']), 'fixed_after_right' => $mistakes->rules()['fixed_after_right']],
            'practiceDefaults' => Practice::DEFAULTS + ['return_days' => implode(', ', Mistakes::DEFAULTS['return_days']), 'fixed_after_right' => Mistakes::DEFAULTS['fixed_after_right']],
        ]);
    }

    public function practice(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'session_size' => ['required', 'integer', 'between:5,40'],
            'revise_size' => ['required', 'integer', 'between:5,40'],
            'mistakes_size' => ['required', 'integer', 'between:3,40'],
            'max_level' => ['required', 'integer', 'between:3,'.Levels::MAX],
            'down_after_wrong' => ['required', 'integer', 'between:1,5'],
            'mistakes_mixed_in' => ['required', 'integer', 'between:0,10'],
            'repeat_after_days' => ['required', 'integer', 'between:1,90'],
            'repeat_family_days' => ['required', 'integer', 'between:7,180'],
            'return_days' => ['required', 'string', 'regex:/^\\s*\\d+(\\s*,\\s*\\d+){0,7}\\s*$/'],
            'fixed_after_right' => ['required', 'integer', 'between:1,5'],
        ], ['return_days.regex' => 'Write the days as numbers separated by commas, for example 1, 3, 7, 14.']);
        $days = array_map('intval', array_map('trim', explode(',', $data['return_days'])));
        if ($days !== array_values(array_unique($days)) || array_filter($days, fn ($d) => $d < 1 || $d > 60) || $days !== collect($days)->sort()->values()->all()) {
            return back()->withErrors(['return_days' => 'Use rising days between 1 and 60, for example 1, 3, 7, 14.']);
        }
        AppSetting::put('practice.rules', array_map('intval', collect($data)->except(['return_days', 'fixed_after_right'])->all()));
        AppSetting::put('mistakes.rules', ['return_days' => $days, 'fixed_after_right' => (int) $data['fixed_after_right']]);

        return back()->with('success', 'Practice rules saved. New practice sittings use them straight away.');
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
