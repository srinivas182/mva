<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\ContentReport;
use App\Services\Content\Publishing;
use App\Services\Content\Reports;
use App\Services\Contributions\AnswerSignals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** HQ → Reports: what students reported, fixing or dismissing it, and the publishing switch. */
class ReportController extends Controller
{
    public function index(Request $request, Reports $reports, AnswerSignals $signals): Response
    {
        return Inertia::render('hq/reports/index', [
            'items' => $reports->queue(),
            'signals' => $signals->listed(), // Sprint 13D
            'rules' => Publishing::rules(),
            'canManage' => Gate::allows('manage-content'),
        ]);
    }

    /** Sprint 13D: the picture of what a student saw when reporting a 3D scene or model. */
    public function snapshot(ContentReport $report): StreamedResponse
    {
        $path = $report->detail['snapshot'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function resolve(Request $request, Reports $reports, string $type, int $id): RedirectResponse
    {
        $outcome = $request->validate(['outcome' => ['required', Rule::in(['fixed', 'dismissed', 'removed'])]])['outcome'];
        $r = $reports->resolve($type, $id, $outcome, $request->user());
        $extra = $r['rescored'] ? " Earlier answers checked again: {$r['rescored']['answers_changed']} changed, {$r['rescored']['mistakes_cleared']} mistakes taken out of notebooks." : '';

        return back()->with('success', match ($outcome) {
            'fixed' => 'Marked as fixed. The students who reported it will see a thank-you note.'.$extra,
            'dismissed' => 'Closed: nothing to fix. It is visible to students again.',
            'removed' => 'Removed from students.',
        });
    }

    public function settings(Request $request): RedirectResponse
    {
        Gate::authorize('manage-content');
        $data = $request->validate(['expert_approval' => ['required', 'boolean'], 'pause_after_reports' => ['required', 'integer', 'between:1,50']]);
        AppSetting::put('content.publishing', ['expert_approval' => (bool) $data['expert_approval'], 'pause_after_reports' => (int) $data['pause_after_reports']]);

        return back()->with('success', $data['expert_approval']
            ? 'Expert approval is on: only approved content reaches students.'
            : 'Expert approval is off: content goes live once it passes the automatic checks.');
    }
}
