<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Rehearsal;
use App\Models\Student;
use App\Services\Exams\ExamChecklist;
use App\Services\Exams\PaperTests;
use App\Services\Exams\Rehearsals;
use App\Services\Learning\Tests;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/** Sprint 20B: exam-day rehearsals, their debriefs and the student's first-10-minutes plan. */
class RehearsalController extends Controller
{
    public function index(Request $request, Rehearsals $rehearsals): JsonResponse
    {
        $student = $request->user();

        return response()->json($rehearsals->forStudent($student) + [
            'checklist_pdf' => URL::temporarySignedRoute('rehearsals.checklist', now()->addHour(), ['student' => $student->id]),
        ]);
    }

    public function start(Request $request, Rehearsal $rehearsal, Rehearsals $rehearsals, Tests $tests, PaperTests $papers): JsonResponse
    {
        $d = $request->validate(['mode' => ['nullable', Rule::in(['screen', 'paper'])]]);
        $attempt = $rehearsals->start($request->user(), $rehearsal, $d['mode'] ?? null);

        return ($attempt->paper['mode'] ?? 'screen') === 'omr'
            ? response()->json(['mode' => 'paper', 'paper' => $papers->status($attempt)])
            : response()->json(['mode' => 'screen', 'test' => $tests->paper($attempt)]);
    }

    public function debrief(Request $request, Rehearsal $rehearsal, Rehearsals $rehearsals): JsonResponse
    {
        $d = $request->validate(['followed_plan' => ['required', Rule::in(['yes', 'partly', 'no'])]]);

        return response()->json(['debrief' => $rehearsals->debrief($request->user(), $rehearsal, $d['followed_plan'])]);
    }

    public function savePlan(Request $request, Rehearsals $rehearsals): JsonResponse
    {
        $d = $request->validate([
            'order' => ['nullable', 'array', 'max:4'], 'order.*' => ['string', 'max:40'],
            'skip_minutes' => ['nullable', 'integer', 'between:1,4'],
            'easy_scan' => ['nullable', 'boolean'],
            'shift' => ['nullable', Rule::in(['morning', 'afternoon'])],
        ]);

        return response()->json(['plan' => $rehearsals->saveFirstTen($request->user(), $d)]);
    }

    /** The exam-day sheet to print: the day plan, the first-10-minutes plan and the kit list. */
    public function checklist(Request $request, Rehearsals $rehearsals, ExamChecklist $checklist): Response
    {
        $student = Student::query()->findOrFail((int) $request->route('student'));
        File::ensureDirectoryExists(storage_path('fonts'));

        return Pdf::loadView('packs.exam-day', ['data' => $rehearsals->forStudent($student), 'kit' => $checklist->forStudent($student), 'name' => $student->name])
            ->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])->download('MVA exam-day plan.pdf');
    }
}
