<?php

namespace App\Http\Controllers;

use App\Models\Pilot;
use App\Models\PilotFeedback;
use App\Models\Student;
use App\Services\Pilots\Pilots;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Sprint 15C: a parent's three-question feedback, from a signed link the student shares. */
class PilotParentController extends Controller
{
    public function show(Pilot $pilot, Student $student): View
    {
        abort_unless($pilot->students()->where('student_id', $student->id)->exists(), 404);

        return view('pilot-parent', [
            'name' => trim(strtok((string) $student->name, ' ') ?: '') ?: 'your child',
            'questions' => Pilots::QUESTIONS['parent'],
            'open' => $pilot->feedbackOpen(),
            'done' => PilotFeedback::query()->where('pilot_id', $pilot->id)->where('respondent', "parent:{$student->id}")->exists(),
            'action' => request()->fullUrl(),
        ]);
    }

    public function store(Request $request, Pilot $pilot, Student $student, Pilots $pilots): View
    {
        abort_unless($pilot->students()->where('student_id', $student->id)->exists(), 404);
        $d = $request->validate(['scores' => ['required', 'array'], 'scores.*' => ['integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
        try {
            $pilots->feedback($pilot, 'parent', "parent:{$student->id}", $d['scores'], $d['comment'] ?? null);
        } catch (ValidationException) {
            abort(410);
        }

        return $this->show($pilot, $student);
    }
}
