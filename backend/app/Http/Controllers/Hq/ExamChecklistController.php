<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Services\Exams\ExamChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sprint 14D: HQ → Exam checklist. Each exam's real date and checklist, drafted from NTA's
 * bulletin. HQ checks every line against this year's bulletin and approves; only then do
 * students see it. Editing after approval changes the draft until it is approved again.
 */
class ExamChecklistController extends Controller
{
    public function index(ExamChecklist $checklist): Response
    {
        $exams = Exam::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']);

        return Inertia::render('hq/exam-checklist', [
            'groups' => $checklist->groups(),
            'exams' => $exams->map(fn (Exam $e) => ['code' => $e->code, 'name' => $e->name] + $checklist->record($e->code))->values(),
        ]);
    }

    public function update(Request $request, string $code, ExamChecklist $checklist): RedirectResponse
    {
        abort_unless(Exam::query()->where('code', $code)->exists(), 404);
        $d = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'exam_time' => ['required', 'date_format:H:i'],
            'reporting' => ['required', 'date_format:H:i'],
            'source' => ['required', 'string', 'max:200'],
            'items' => ['required', 'array'],
            'items.*' => ['array', 'max:20'],
            'items.*.*' => ['nullable', 'string', 'max:300'],
        ]);
        $d['items'] = array_intersect_key($d['items'], array_flip($checklist->groups()));
        $checklist->saveDraft($code, $d);
        AuditLog::record('exam_checklist.saved', null, ['exam' => $code]);

        return back()->with('success', 'Draft saved. Students see it after you approve it.');
    }

    public function approve(Request $request, string $code, ExamChecklist $checklist): RedirectResponse
    {
        abort_unless(Exam::query()->where('code', $code)->exists(), 404);
        $draft = $checklist->record($code)['draft'];
        if (! ($draft['date'] ?? null)) {
            return back()->withErrors(['date' => 'Add the exam date from NTA before approving.']);
        }
        $checklist->approve($code, $request->user());
        AuditLog::record('exam_checklist.approved', null, ['exam' => $code, 'date' => $draft['date']]);

        return back()->with('success', 'Approved. Students taking this exam now see the countdown and checklist.');
    }

    public function reset(string $code, ExamChecklist $checklist): RedirectResponse
    {
        abort_unless(Exam::query()->where('code', $code)->exists(), 404);
        $draft = $checklist->fromBulletin($code);
        $draft['date'] = $checklist->record($code)['draft']['date'] ?? null;
        $checklist->saveDraft($code, $draft);

        return back()->with('success', 'Draft reset to the bulletin summary. Check each line against this year\'s bulletin.');
    }
}
