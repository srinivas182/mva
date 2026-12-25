<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\PromiseClaim;
use App\Services\Learning\ImprovementPromise;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 18D: HQ → Improvement promise — claims, mentor reviews and the rules. */
class PromiseController extends Controller
{
    public function index(ImprovementPromise $promise): Response
    {
        return Inertia::render('hq/promise/index', [
            'rules' => $promise->rules(),
            'claims' => PromiseClaim::query()->with(['student:id,name,phone', 'exam:id,name'])->latest('id')->limit(200)->get()
                ->map(fn (PromiseClaim $c) => $c->only(['id', 'readiness_before', 'readiness_now', 'weeks_on_plan', 'review_status', 'review_note', 'created_at', 'reviewed_at'])
                    + ['student' => $c->student?->name ?: 'Student #'.$c->student_id, 'exam' => $c->exam?->name]),
        ]);
    }

    public function review(Request $request, PromiseClaim $claim): RedirectResponse
    {
        $d = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $claim->update(['review_status' => 'done', 'review_note' => $d['note'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        AuditLog::record('promise.reviewed', $claim, [], 'user', $request->user()->id);

        return back()->with('success', 'Mentor review saved.');
    }

    public function rules(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'days_per_week' => ['required', 'integer', 'min:3', 'max:7'], 'weeks' => ['required', 'integer', 'min:4', 'max:12'],
            'free_months' => ['required', 'integer', 'min:1', 'max:3'], 'cooldown_days' => ['required', 'integer', 'min:30', 'max:365'],
        ]);
        AppSetting::put('promise.rules', $d);
        AuditLog::record('promise.rules', null, $d, 'user', $request->user()->id);

        return back()->with('success', 'Promise rules saved.');
    }
}
