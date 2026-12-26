<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\Costs\Rates;
use App\Services\Costs\UnitEconomics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Unit economics: cost per student, what MVA keeps, and a sustainable commission. */
class EconomicsController extends Controller
{
    public function index(UnitEconomics $economics, Rates $rates): Response
    {
        return Inertia::render('hq/economics/index', [
            'assumptions' => $economics->assumptions(),
            'result' => $economics->calculate(),
            'rates' => $rates->all(),
            'plan' => $economics->plan(), // Sprint 25D: years 1–3
        ]);
    }

    public function assumptions(Request $request): RedirectResponse
    {
        $rules = collect(UnitEconomics::DEFAULTS)->mapWithKeys(fn ($v, $k) => [$k => ['required', 'numeric', 'min:0', 'max:100000000']])->all();
        $rules['gst_pct'][] = 'max:100';
        $rules['gateway_pct'][] = 'max:100';
        $rules['refunds_pct'][] = 'max:100';
        $rules['target_margin_pct'][] = 'max:100';
        $rules['price_inr'][] = 'gt:0';
        AppSetting::put('economics.assumptions', array_map('floatval', $request->validate($rules)));

        return back()->with('success', 'Recalculated.');
    }

    public function rates(Request $request, Rates $rates): RedirectResponse
    {
        $data = $request->validate([
            'usd_inr' => ['required', 'numeric', 'min:1', 'max:1000'],
            'ai' => ['required', 'array'], 'ai.*.in' => ['required', 'numeric', 'min:0', 'max:1000'], 'ai.*.out' => ['required', 'numeric', 'min:0', 'max:1000'],
            'message' => ['required', 'array'], 'message.whatsapp_auth' => ['required', 'numeric', 'min:0', 'max:100'],
            'message.whatsapp_utility' => ['required', 'numeric', 'min:0', 'max:100'], 'message.sms' => ['required', 'numeric', 'min:0', 'max:100'],
            'voice_per_million_chars' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'presenter_per_minute' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'render_per_hour' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);
        $rates->save($data);

        return back()->with('success', 'Rates saved. All reports now use them.');
    }
}
