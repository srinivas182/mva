<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\GateReview;
use App\Models\Unit;
use App\Services\Gate\GateOne;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Gate 1: pilot chapters, what is complete, judges' scorecards and HQ's go / fix decision. */
class GateController extends Controller
{
    public function show(Request $request, GateOne $gate): Response
    {
        $units = Unit::query()->whereIn('id', $gate->unitIds())->get();
        $manage = $request->user()->can('manage-content');

        return Inertia::render('gate/index', [
            'chapters' => $units->map(fn (Unit $u) => $gate->chapter($u))->values(),
            'criteria' => GateReview::CRITERIA,
            'target' => $gate->questionsPerLevel(),
            'rates' => $gate->rates(),
            'choices' => $manage ? $gate->choices() : [],
            'selected' => $gate->unitIds(),
            'decision' => AppSetting::get('gate1.decision'),
            'me' => $request->user()->id,
            'manage' => $manage,
        ]);
    }

    public function units(Request $request, GateOne $gate): RedirectResponse
    {
        $data = $request->validate(['unit_ids' => ['required', 'array', 'min:1', 'max:6'], 'unit_ids.*' => ['integer', 'exists:units,id'], 'target' => ['required', 'integer', 'between:1,50']]);
        $gate->setUnits($data['unit_ids']);
        AppSetting::put('gate1.questions_per_level', (int) $data['target']);

        return back()->with('success', 'Pilot chapters saved.');
    }

    public function rates(Request $request): RedirectResponse
    {
        $rules = collect(GateOne::RATE_KEYS)->mapWithKeys(fn ($k) => [$k => ['nullable', 'numeric', 'min:0', 'max:1000000']])->all();
        AppSetting::put('gate1.rates', $request->validate($rules));

        return back()->with('success', 'Rates saved.');
    }

    public function score(Request $request, Unit $unit, GateOne $gate): RedirectResponse
    {
        $rules = ['verdict' => ['required', Rule::in(['go', 'fix'])], 'comment' => ['nullable', 'string', 'max:3000'], 'scores' => ['required', 'array']];
        foreach (array_keys(GateReview::CRITERIA) as $k) {
            $rules["scores.{$k}"] = ['required', 'integer', 'between:1,5'];
        }
        $gate->score($unit, $request->user(), $request->validate($rules));

        return back()->with('success', 'Scorecard saved.');
    }

    public function decide(Request $request, GateOne $gate): RedirectResponse
    {
        $data = $request->validate(['verdict' => ['required', Rule::in(['go', 'fix'])], 'note' => ['nullable', 'string', 'max:3000']]);
        $gate->decide($data, $request->user());

        return back()->with('success', $data['verdict'] === 'go' ? 'Gate 1 passed. The student app can start.' : 'Gate 1: fixes first.');
    }
}
