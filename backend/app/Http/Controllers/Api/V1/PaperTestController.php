<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\OmrSheet;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Services\Exams\PaperTests;
use App\Services\Learning\Tests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Sprint 14B: a student's own paper test with an MVA answer sheet, read from a photo. */
class PaperTestController extends Controller
{
    public function __construct(private readonly PaperTests $papers, private readonly Tests $tests) {}

    public function start(Request $request): JsonResponse
    {
        $d = $request->validate([
            'kind' => ['required', Rule::in(['chapter', 'mini_mock', 'mock'])],
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'unit_id' => ['required_if:kind,chapter', 'nullable', 'integer', 'exists:units,id'],
        ]);
        $exam = Exam::query()->findOrFail($d['exam_id']);
        abort_unless($this->tests->exams($request->user())->contains('id', $exam->id), 422, 'Choose this exam in your profile first.');
        $unit = isset($d['unit_id']) ? Unit::query()->findOrFail($d['unit_id']) : null;
        $a = $this->papers->startForStudent($request->user(), $d['kind'], $exam, $unit);

        return response()->json(['paper' => $this->papers->status($a)]);
    }

    public function show(Request $request, TestAttempt $test): JsonResponse
    {
        $this->mine($request, $test);

        return response()->json(['paper' => $this->papers->status($test)]);
    }

    public function scan(Request $request, TestAttempt $test): JsonResponse
    {
        $this->mine($request, $test);
        $request->validate(['photo' => ['required', 'image', 'max:15360']]);
        abort_if($test->status === 'submitted', 409, 'This test is already marked.');
        $this->papers->read($request->file('photo'), OmrSheet::query()->where('test_attempt_id', $test->id)->firstOrFail());

        return response()->json(['paper' => $this->papers->status($test->fresh())]);
    }

    public function confirm(Request $request, TestAttempt $test): JsonResponse
    {
        $this->mine($request, $test);
        $d = $request->validate(['answers' => ['present', 'array']]);
        $done = $this->papers->confirm(OmrSheet::query()->where('test_attempt_id', $test->id)->firstOrFail(), $test, $d['answers']);

        return response()->json(['test_id' => $done->id, 'score' => $done->score, 'max_score' => $done->max_score]);
    }

    /** Signed links (the phone opens them in the browser to print). */
    public function questions(TestAttempt $attempt): Response
    {
        return response($this->papers->questionPaperPdf($attempt->title, $attempt->paper + ['minutes' => $attempt->minutes]), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="mva-question-paper.pdf"',
        ]);
    }

    public function sheet(TestAttempt $attempt): Response
    {
        return response($this->papers->sheetsPdf(OmrSheet::query()->where('test_attempt_id', $attempt->id)->get(), $attempt->title), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="mva-answer-sheet.pdf"',
        ]);
    }

    private function mine(Request $request, TestAttempt $test): void
    {
        abort_unless($test->student_id === $request->user()->id && ($test->paper['mode'] ?? null) === 'omr', 404);
    }
}
