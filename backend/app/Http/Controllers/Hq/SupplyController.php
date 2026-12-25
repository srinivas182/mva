<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\Content\QuestionSupply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 16C: HQ → Question supply. */
class SupplyController extends Controller
{
    public function index(Request $request, QuestionSupply $supply): Response
    {
        $cells = $supply->cells();
        $show = $request->query('show') === 'all' ? $cells : $cells->where('thin', true);

        return Inertia::render('hq/supply/index', [
            'rules' => $supply->rules(),
            'defaults' => QuestionSupply::DEFAULTS,
            'summary' => ['cells' => $cells->count(), 'thin' => $cells->where('thin', true)->count(), 'active_cells' => $cells->where('active', '>', 0)->count()],
            'cells' => $show->take(200)->values(),
            'show' => $request->query('show') === 'all' ? 'all' : 'thin',
            'history' => $supply->history(),
        ]);
    }

    public function rules(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'buffer' => ['required', 'integer', 'between:1,200'],
            'active_days' => ['required', 'integer', 'between:7,90'],
            'ai_budget_inr' => ['required', 'numeric', 'between:0,100000'],
            'inr_per_ai_question' => ['required', 'numeric', 'between:0.01,100'],
            'max_cells' => ['required', 'integer', 'between:1,500'],
        ]);
        $d['enabled'] = (int) $d['enabled'];
        AppSetting::put('supply.rules', $d);
        AuditLog::record('supply.rules', null, $d);

        return back()->with('success', 'Saved. Tonight\'s refill uses these rules.');
    }

    public function refill(QuestionSupply $supply): RedirectResponse
    {
        $run = $supply->refill();

        return back()->with('success', "Refill done: {$run->from_templates} template variants made, {$run->ai_requested} AI questions requested.");
    }
}
