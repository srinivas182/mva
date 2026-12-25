<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PastQuestion;
use App\Models\Question;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Services\Content\PastSolutions;
use App\Services\Learning\Tests;
use App\Services\Media\SolveScene;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 20C: solve-with-me board videos for real past questions and for a submitted test's questions. */
class SolveVideoController extends Controller
{
    public function pastForUnit(Request $request, Unit $unit, PastSolutions $solutions): JsonResponse
    {
        return response()->json(['questions' => $solutions->forUnit($request->user(), $unit)]);
    }

    public function pastScene(Request $request, PastQuestion $pastQuestion, PastSolutions $solutions): JsonResponse
    {
        $exams = app(Tests::class)->exams($request->user())->pluck('id');
        abort_unless($exams->contains($pastQuestion->paper->exam_id) && ! $pastQuestion->needs_review, 404);

        return response()->json($solutions->scene($pastQuestion));
    }

    /** After a test is submitted, each of its questions can be watched being solved. */
    public function testScene(Request $request, TestAttempt $test, Question $question, SolveScene $scenes): JsonResponse
    {
        abort_unless($test->student_id === $request->user()->id && $test->status === 'submitted', 404);
        $response = $test->responses()->where('question_id', $question->id)->first();
        abort_unless($response && $question->solution_steps, 404);
        $teacher = PastSolutions::TEACHERS[$question->topic?->unit?->subject?->name ?? ''] ?? 'Gargi';
        // The trap is the reason the student's own wrong choice looked right, when there is one.
        $chosen = $response->answer['value'] ?? null;
        $trap = is_string($chosen) ? (collect($question->options ?? [])->firstWhere('label', $chosen)['why_tempting'] ?? collect($question->options ?? [])->firstWhere('label', $chosen)['why_not'] ?? null) : null;
        $options = collect($question->options ?? [])->pluck('text')->all();

        return response()->json([
            'title' => 'Question '.$response->position, 'teacher' => $teacher,
            'scenes' => $scenes->build($question->stem, $options, $question->solution_steps, $trap, $teacher), 'ai_note' => true,
        ]);
    }
}
