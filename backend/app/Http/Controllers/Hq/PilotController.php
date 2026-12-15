<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\Pilot;
use App\Services\Pilots\DemoPilot;
use App\Services\Pilots\GateThree;
use App\Services\Pilots\PilotReport;
use App\Services\Pilots\Pilots;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Sprint 15C: HQ → Pilots. Set up, lock and run a pilot. */
class PilotController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('hq/pilots/index', [
            'pilots' => Pilot::query()->with('exam:id,name')->withCount('students')->latest('id')->get()->map(fn (Pilot $p) => [
                'id' => $p->id, 'name' => $p->name, 'exam' => $p->exam?->name, 'status' => $p->status, 'demo' => $p->demo,
                'starts_on' => $p->starts_on?->toDateString(), 'students' => $p->students_count,
            ]),
            'exams' => Exam::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'demo' => app(DemoPilot::class)->exists(),
        ]);
    }

    public function store(Request $request, Pilots $pilots): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'exam_id' => ['required', 'exists:exams,id'], 'weeks' => ['nullable', 'integer', 'between:4,26']]);
        $pilot = $pilots->create($d, $request->user());

        return redirect("/hq/pilots/{$pilot->id}")->with('success', 'Pilot created. Choose its batches and check the success criteria before starting.');
    }

    public function show(Pilot $pilot, Pilots $pilots): Response
    {
        return Inertia::render('hq/pilots/show', [
            'pilot' => ['id' => $pilot->id, 'name' => $pilot->name, 'exam' => $pilot->exam?->name, 'status' => $pilot->status, 'demo' => $pilot->demo, 'weeks' => $pilot->weeks,
                'window_days' => $pilot->window_days, 'criteria' => $pilot->criteria, 'locked_at' => $pilot->locked_at?->toIso8601String(),
                'starts_on' => $pilot->starts_on?->toDateString(), 'endline_on' => $pilot->endlineOn()?->toDateString(), 'open_check' => $pilot->openCheck(),
                'feedback_open' => $pilot->feedbackOpen(),
                'papers' => collect($pilot->papers ?? [])->map(fn ($p) => ['title' => $p['title'], 'questions' => $p['count'], 'minutes' => $p['minutes']])],
            'groups' => $pilot->batches()->pluck('group', 'batch_id'),
            'batches' => $pilots->batchOptions(),
            'progress' => $pilot->status === 'draft' ? null : $pilots->progress($pilot),
            'questions' => Pilots::QUESTIONS,
        ]);
    }

    public function update(Request $request, Pilot $pilot, Pilots $pilots): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'weeks' => ['required', 'integer', 'between:4,26'],
            'criteria' => ['required', 'array'], 'criteria.*.key' => ['required', 'string'], 'criteria.*.target' => ['required', 'numeric', 'min:0', 'max:100'],
            'groups' => ['array'], 'groups.*' => [Rule::in(['pilot', 'comparison', ''])],
        ]);
        $pilots->update($pilot, $d);
        $pilots->setBatches($pilot, array_filter($d['groups'] ?? []));

        return back()->with('success', 'Saved.');
    }

    public function start(Request $request, Pilot $pilot, Pilots $pilots): RedirectResponse
    {
        $pilots->start($pilot, $request->user());

        return back()->with('success', 'Started. The criteria are locked and the starting check is open for '.$pilot->window_days.' days.');
    }

    /** Sprint 15D: the pilot analysis and the Gate 3 checklist. */
    public function report(Pilot $pilot, PilotReport $reports, GateThree $gate): Response
    {
        abort_if($pilot->status === 'draft', 404);
        $report = $reports->build($pilot);

        return Inertia::render('hq/pilots/report', ['id' => $pilot->id, 'report' => $report, 'gate' => $gate->check($pilot, $report)]);
    }

    public function pdf(Pilot $pilot, PilotReport $reports, GateThree $gate): HttpResponse
    {
        abort_if($pilot->status === 'draft', 404);
        $report = $reports->build($pilot);
        $name = 'pilot-report-'.$pilot->id.($pilot->demo ? '-demo' : '').'.pdf';

        return Pdf::loadView('pilots.report', ['r' => $report, 'gate' => $gate->check($pilot, $report)])->setPaper('a4')->download($name);
    }

    /** Sprint 15D: a clearly marked demo pilot to rehearse the flow and Gate 3, or remove it. */
    public function demo(Request $request, DemoPilot $demo): RedirectResponse
    {
        if ($request->boolean('remove')) {
            $demo->remove();
            AuditLog::record('pilot.demo_removed', null, []);

            return redirect('/hq/pilots')->with('success', 'Demo pilot and its sample students removed.');
        }
        $pilot = $demo->create($request->user());
        AuditLog::record('pilot.demo_created', $pilot, []);

        return redirect("/hq/pilots/{$pilot->id}/report")->with('success', 'Demo pilot created with sample data. It is kept out of HQ → Outcomes.');
    }

    public function end(Pilot $pilot, Pilots $pilots): RedirectResponse
    {
        $pilots->end($pilot);

        return back()->with('success', 'Pilot ended.');
    }
}
