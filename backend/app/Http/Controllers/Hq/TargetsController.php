<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CollegeTarget;
use App\Models\Exam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 17B: HQ → Dream-college goals (last year's official closing scores). */
class TargetsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('hq/targets/index', [
            'exams' => Exam::query()->orderBy('name')->get(['id', 'name']),
            'targets' => CollegeTarget::query()->with('exam:id,name')->orderBy('exam_id')->orderBy('name')->get()
                ->map(fn (CollegeTarget $t) => $t->only(['id', 'exam_id', 'name', 'category', 'closing_score', 'year', 'source_url', 'active']) + ['exam' => $t->exam?->name]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $t = CollegeTarget::create($this->validated($request) + ['active' => true]);
        AuditLog::record('target.added', $t, []);

        return back()->with('success', 'Goal added. Students can choose it now.');
    }

    public function update(Request $request, CollegeTarget $target): RedirectResponse
    {
        $target->update($this->validated($request) + ['active' => $request->boolean('active', true)]);
        AuditLog::record('target.updated', $target, []);

        return back()->with('success', 'Goal saved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:40'],
            'closing_score' => ['required', 'integer', 'between:1,1000'],
            'year' => ['required', 'integer', 'between:2015,2100'],
            // Only official numbers: the page from KEA, MCC, JoSAA or the exam body.
            'source_url' => ['required', 'url:https', 'max:500'],
        ]);
    }
}
