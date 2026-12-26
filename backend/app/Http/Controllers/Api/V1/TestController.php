<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\PlanTask;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Learning\Tests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tests and mocks (Sprint 6): start or resume, save as you go, submit, analysis and review. */
class TestController extends Controller
{
    public function __construct(private Tests $tests) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->tests->hub($request->user()));
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Tests::KINDS)],
            'exam_id' => ['nullable', 'integer', 'exists:exams,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'plan_task_id' => ['nullable', 'integer'],
            'paper' => ['nullable', 'integer', 'between:1,2'],
        ]);
        $student = $request->user();
        $topic = isset($data['topic_id']) ? Topic::find($data['topic_id']) : null;
        $unit = isset($data['unit_id']) ? Unit::find($data['unit_id']) : $topic?->unit;
        $exams = $this->tests->exams($student);
        $exam = isset($data['exam_id']) ? Exam::find($data['exam_id'])
            : ($unit ? $exams->first(fn (Exam $e) => $e->id === $unit->subject?->exam_id) : null) ?? $exams->first();
        abort_unless($exam, 422, 'Choose your exam in your profile first.');
        $task = isset($data['plan_task_id']) ? PlanTask::query()->where('student_id', $student->id)->find($data['plan_task_id']) : null;

        return response()->json(['test' => $this->tests->paper($this->tests->start($student, $data['kind'], $exam, $unit, $task, false, $topic, $data['paper'] ?? null))]);
    }

    public function show(Request $request, TestAttempt $test): JsonResponse
    {
        $this->own($request, $test);

        return response()->json(['test' => $this->tests->paper($test)] + ($test->status === 'submitted' ? ['analysis' => $test->analysis, 'score' => $test->score] : []));
    }

    public function save(Request $request, TestAttempt $test): JsonResponse
    {
        $this->own($request, $test);
        $this->tests->save($test, $this->responses($request));

        return response()->json(['saved' => true, 'seconds_left' => max(0, now()->diffInSeconds($test->deadline_at, false))]);
    }

    public function submit(Request $request, TestAttempt $test): JsonResponse
    {
        $this->own($request, $test);
        $done = $this->tests->submit($test, $request->has('responses') ? $this->responses($request) : []);

        return response()->json(['score' => $done->score, 'max_score' => $done->max_score, 'analysis' => $done->analysis, 'title' => $done->title]);
    }

    public function review(Request $request, TestAttempt $test): JsonResponse
    {
        $this->own($request, $test);

        return response()->json(['questions' => $this->tests->review($test)]);
    }

    private function responses(Request $request): array
    {
        return $request->validate([
            'responses' => ['array', 'max:200'],
            'responses.*.question_id' => ['required', 'integer'],
            'responses.*.answer' => ['nullable'],
            'responses.*.answer.*' => ['string', 'max:4'],
            'responses.*.marked' => ['boolean'],
            'responses.*.visited' => ['boolean'],
            'responses.*.seconds' => ['nullable', 'integer', 'min:0'],
        ])['responses'] ?? [];
    }

    private function own(Request $request, TestAttempt $test): void
    {
        abort_unless($test->student_id === $request->user()->id, 404);
    }
}
