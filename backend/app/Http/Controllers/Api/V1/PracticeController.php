<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Unit;
use App\Services\Learning\Drills;
use App\Services\Learning\ExplainBack;
use App\Services\Learning\Flashcards;
use App\Services\Learning\Mistakes;
use App\Services\Learning\Planner;
use App\Services\Learning\Practice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Practice (Sprint 5): the ladder, hints, feedback, mistake notebook, flashcards and examiner card. */
class PracticeController extends Controller
{
    public function __construct(private Practice $practice) {}

    public function overview(Request $request, Planner $planner, Flashcards $cards): JsonResponse
    {
        $student = $request->user();

        return response()->json($this->practice->overview($student, $planner) + ['flashcards_due' => $cards->dueCount($student)]);
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['practice', 'revise', 'mistakes', 'recap_week', 'ncert'])],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'plan_task_id' => ['nullable', 'integer', 'exists:plan_tasks,id'],
        ]);
        $task = isset($data['plan_task_id']) ? PlanTask::find($data['plan_task_id']) : null;
        $unit = isset($data['unit_id']) ? Unit::find($data['unit_id']) : null;
        $session = $this->practice->start($request->user(), $data['kind'], $unit, $task);

        return response()->json($this->state($session));
    }

    public function show(Request $request, PracticeSession $session): JsonResponse
    {
        $this->own($request, $session);

        return response()->json($this->state($session));
    }

    public function hint(Request $request, PracticeSession $session): JsonResponse
    {
        $this->own($request, $session);
        $id = (int) $request->validate(['question_id' => ['required', 'integer']])['question_id'];

        return response()->json($this->practice->hint($session, $id));
    }

    public function answer(Request $request, PracticeSession $session): JsonResponse
    {
        $this->own($request, $session);
        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'answer' => ['nullable'],
            'answer.*' => ['string', 'max:4'],
            'skipped' => ['boolean'],
            'confidence' => ['nullable', Rule::in(Practice::CONFIDENCE)],
            'seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json($this->practice->answer($session, $data));
    }

    public function stop(Request $request, PracticeSession $session): JsonResponse
    {
        $this->own($request, $session);
        $s = $this->practice->stop($session);

        return response()->json(['summary' => $s->exists ? $s->summary : null]);
    }

    public function cause(Request $request, PracticeAttempt $attempt, Mistakes $mistakes): JsonResponse
    {
        abort_unless($attempt->student_id === $request->user()->id, 404);
        $cause = $request->validate(['cause' => ['required', Rule::in(Mistakes::CAUSES)]])['cause'];
        $mistakes->tag($attempt, $cause);

        return response()->json(['ok' => true]);
    }

    /** Sprint 18D: spot the trap and be the examiner. */
    public function drills(Request $request, Drills $drills): JsonResponse
    {
        $unit = $request->validate(['unit_id' => ['nullable', 'integer', 'exists:units,id']])['unit_id'] ?? null;

        return response()->json($drills->deck($request->user(), $unit));
    }

    /** Sprint 18C: "explain it back" after a guided solve. */
    public function explain(Request $request, PracticeAttempt $attempt, ExplainBack $explain): JsonResponse
    {
        abort_unless($attempt->student_id === $request->user()->id, 404);
        $min = (int) $explain->rules()['min_chars'];
        $text = $request->validate(['text' => ['required', 'string', "min:{$min}", 'max:1200']])['text'];

        return response()->json($explain->check($request->user(), $attempt, trim($text)));
    }

    public function notebook(Request $request, Mistakes $mistakes): JsonResponse
    {
        return response()->json($mistakes->notebook($request->user()) + [
            'causes' => collect(Mistakes::CAUSES)->reject(fn ($c) => $c === 'new')->map(fn ($c) => ['key' => $c, 'label' => __("practice.causes.$c")])->values()->all(),
        ]);
    }

    public function examiner(Request $request, Unit $unit): JsonResponse
    {
        return response()->json($this->practice->examiner($request->user(), $unit));
    }

    public function flashcards(Request $request, Flashcards $cards): JsonResponse
    {
        return response()->json($cards->due($request->user()));
    }

    public function review(Request $request, Flashcards $cards): JsonResponse
    {
        $data = $request->validate(['item_id' => ['required', 'integer'], 'card' => ['required', 'integer', 'min:0'], 'knew' => ['required', 'boolean']]);
        $row = $cards->review($request->user(), (int) $data['item_id'], (int) $data['card'], (bool) $data['knew']);

        return response()->json(['box' => $row->box, 'due_on' => $row->due_on->toDateString()]);
    }

    private function own(Request $request, PracticeSession $session): void
    {
        abort_unless($session->student_id === $request->user()->id, 404);
    }

    private function state(PracticeSession $session): array
    {
        $step = $this->practice->step($session);
        if (! $step && $session->status !== 'completed') {
            $session = $this->practice->complete($session);
        }

        return [
            'session' => ['id' => $session->id, 'kind' => $session->kind, 'unit_id' => $session->unit_id, 'chapter' => $session->unit?->title, 'status' => $session->status, 'level' => $session->level],
            'next' => $step,
            'summary' => $session->status === 'completed' ? $session->summary : null,
        ];
    }

    public function pack(Request $request, Unit $unit): JsonResponse
    {
        return response()->json($this->practice->pack($request->user(), $unit));
    }

    /** Sprint 13D: what changed in a pack already on the phone. */
    public function packChanges(Request $request, Unit $unit): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['present', 'array', 'max:300'],
            'ids.*' => ['integer'],
            'since' => ['required', 'date'],
        ]);

        return response()->json($this->practice->packChanges($unit, $data['ids'], Carbon::parse($data['since'])->utc()));
    }

    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sittings' => ['required', 'array', 'max:20'],
            'sittings.*.unit_id' => ['required', 'integer'],
            'sittings.*.plan_task_id' => ['nullable', 'integer'],
            'sittings.*.finished' => ['boolean'],
            'sittings.*.answers' => ['required', 'array', 'max:100'],
            'sittings.*.answers.*.client_id' => ['required', 'string', 'max:40'],
            'sittings.*.answers.*.question_id' => ['required', 'integer'],
            'sittings.*.answers.*.answer' => ['nullable'],
            'sittings.*.answers.*.skipped' => ['boolean'],
            'sittings.*.answers.*.confidence' => ['nullable', Rule::in(Practice::CONFIDENCE)],
            'sittings.*.answers.*.hints_used' => ['nullable', 'integer', 'min:0'],
            'sittings.*.answers.*.seconds' => ['nullable', 'integer', 'min:0'],
            'sittings.*.answers.*.cause' => ['nullable', 'string', 'max:12'],
        ]);

        return response()->json($this->practice->sync($request->user(), $data['sittings']));
    }
}
