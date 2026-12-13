<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Diagnostic;
use App\Models\StudentProfile;
use App\Services\Learning\DiagnosticEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Onboarding (exam choice, study time, tip times) and the starting check. Needs consent. */
class OnboardingController extends Controller
{
    private const TIME = ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

    public function show(Request $request): JsonResponse
    {
        $year = (int) now()->year;
        $p = $request->user()->profile;

        return response()->json([
            'checks' => $request->user()->diagnostics()->orderBy('id')->get(['id', 'track', 'status'])->toArray(),
            'profile' => $p ? $p->only(['exam_choice', 'class_level', 'exam_year', 'daily_minutes', 'tip_morning', 'tip_night', 'quiet_start', 'quiet_end', 'notifications_ok']) : null,
            'options' => [
                'exam_choice' => StudentProfile::CHOICES, 'class_level' => StudentProfile::CLASSES,
                'exam_year' => [$year + 1, $year + 2], 'daily_minutes' => [60, 90, 120, 180, 240, 300],
                'defaults' => ['tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00'],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $year = (int) now()->year;
        $data = $request->validate([
            'exam_choice' => ['required', Rule::in(array_keys(StudentProfile::CHOICES))],
            'class_level' => ['required', Rule::in(array_keys(StudentProfile::CLASSES))],
            'exam_year' => ['required', 'integer', 'between:'.$year.','.($year + 2)],
            'daily_minutes' => ['required', 'integer', 'between:30,600'],
            'tip_morning' => self::TIME, 'tip_night' => self::TIME, 'quiet_start' => self::TIME, 'quiet_end' => self::TIME,
            'notifications_ok' => ['required', 'boolean'],
        ]);
        $student = $request->user();
        StudentProfile::updateOrCreate(['student_id' => $student->id], $data + ['onboarded_at' => now()]);
        AuditLog::record('student.onboarded', $student, ['exam_choice' => $data['exam_choice']], 'student', $student->id);

        return response()->json(['student' => AuthController::profile($student->fresh())]);
    }

    public function startDiagnostic(Request $request, DiagnosticEngine $engine): JsonResponse
    {
        $track = $request->validate(['track' => ['required', Rule::in(array_keys(DiagnosticEngine::TRACK_EXAM))]])['track'];
        $d = $engine->start($request->user(), $track);

        return response()->json(['diagnostic' => $this->summary($d), 'next' => $engine->next($d)]);
    }

    public function next(Request $request, Diagnostic $diagnostic, DiagnosticEngine $engine): JsonResponse
    {
        $this->own($request, $diagnostic);

        return response()->json(['diagnostic' => $this->summary($diagnostic), 'next' => $engine->next($diagnostic)]);
    }

    public function answer(Request $request, Diagnostic $diagnostic, DiagnosticEngine $engine): JsonResponse
    {
        $this->own($request, $diagnostic);
        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'skipped' => ['boolean'],
            'answer' => ['nullable', 'required_unless:skipped,true'],
            'seconds' => ['required', 'integer', 'min:0', 'max:3600'],
        ]);
        $result = $engine->answer($diagnostic, $data);

        return response()->json($result + ['diagnostic' => $this->summary($diagnostic->fresh())]);
    }

    public function map(Request $request, Diagnostic $diagnostic): JsonResponse
    {
        $this->own($request, $diagnostic);
        abort_unless($diagnostic->status === 'completed', 409, 'Finish the check first.');

        return response()->json(['map' => $diagnostic->result, 'student' => AuthController::profile($request->user())]);
    }

    private function own(Request $request, Diagnostic $d): void
    {
        abort_unless($d->student_id === $request->user()->id, 404);
    }

    private function summary(Diagnostic $d): array
    {
        return ['id' => $d->id, 'track' => $d->track, 'status' => $d->status, 'subjects' => array_column($d->plan, 'name'), 'minutes_used' => intdiv($d->seconds_used, 60)];
    }
}
