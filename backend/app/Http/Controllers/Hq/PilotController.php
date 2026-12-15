<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Pilot;
use App\Services\Pilots\Pilots;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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

    public function end(Pilot $pilot, Pilots $pilots): RedirectResponse
    {
        $pilots->end($pilot);

        return back()->with('success', 'Pilot ended.');
    }
}
