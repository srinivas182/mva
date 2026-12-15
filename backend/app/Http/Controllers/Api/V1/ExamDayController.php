<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExamDay;
use App\Services\Exams\ExamDays;
use App\Services\Exams\PaperTests;
use App\Services\Learning\Tests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sprint 14C: Mayura Exam Day for the student. */
class ExamDayController extends Controller
{
    public function index(Request $request, ExamDays $days): JsonResponse
    {
        return response()->json(['exam_days' => $days->forStudent($request->user())]);
    }

    public function start(Request $request, ExamDay $day, ExamDays $days, Tests $tests, PaperTests $papers): JsonResponse
    {
        $d = $request->validate(['mode' => ['nullable', Rule::in(['screen', 'paper'])]]);
        $attempt = $days->start($request->user(), $day, $d['mode'] ?? 'screen');

        return ($attempt->paper['mode'] ?? 'screen') === 'omr'
            ? response()->json(['mode' => 'paper', 'paper' => $papers->status($attempt)])
            : response()->json(['mode' => 'screen', 'test' => $tests->paper($attempt)]);
    }
}
