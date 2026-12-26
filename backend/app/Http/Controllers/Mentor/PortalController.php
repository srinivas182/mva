<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\AlumniRequest;
use App\Models\CounsellorReferral;
use App\Models\Student;
use App\Models\StudyAlert;
use App\Services\College\Alumni;
use App\Services\College\Mentors;
use App\Services\Outcomes\EarlyWarning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10C: the mentor dashboard (college mentors and MVA's own mentors). */
class PortalController extends Controller
{
    public function __construct(private readonly Mentors $mentors) {}

    public function index(Request $request): Response
    {
        return Inertia::render('mentor/index', [
            'alumniRequests' => app(Alumni::class)->pendingFor($request->user()), // Sprint 23E
            'week' => $this->mentors->thisWeek($request->user()), 'cards' => Mentors::CARDS,
            'alerts' => app(EarlyWarning::class)->openFor($this->mentors->students($request->user())->pluck('id')->all()), // Sprint 15B
        ]);
    }

    /** Sprint 15B: "I checked in" on an early warning. */
    public function alertDone(Request $request, StudyAlert $alert, EarlyWarning $warnings): RedirectResponse
    {
        $warnings->checkedIn($alert, $request->user());

        return back()->with('success', 'Thank you for checking in.');
    }

    public function student(Request $request, Student $student): Response
    {
        return Inertia::render('mentor/student', [
            'student' => $this->mentors->student($request->user(), $student),
            'cards' => Mentors::CARDS, 'metrics' => Mentors::METRICS, 'reasons' => CounsellorReferral::REASONS,
        ]);
    }

    public function send(Request $request, Student $student): RedirectResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:cheer,note,goal'], 'card' => ['required_if:kind,cheer', 'nullable', 'string'],
            'text' => ['required_if:kind,note', 'nullable', 'string', 'max:300'], 'metric' => ['required_if:kind,goal', 'nullable', 'string'],
            'target' => ['required_if:kind,goal', 'nullable', 'integer', 'between:1,14']]);
        match ($d['kind']) {
            'cheer' => $this->mentors->cheer($request->user(), $student, $d['card']),
            'note' => $this->mentors->note($request->user(), $student, $d['text']),
            'goal' => $this->mentors->goal($request->user(), $student, $d['metric'], (int) $d['target']),
        };

        return back()->with('success', $d['kind'] === 'goal' ? 'Goal sent. The student can accept it or change the number.' : 'Sent. It shows in the student\'s app.');
    }

    public function checkin(Request $request, Student $student): RedirectResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'max:600']]);
        $this->mentors->checkin($request->user(), $student, $d['text']);

        return back()->with('success', 'Check-in saved for this week.');
    }

    public function refer(Request $request, Student $student): RedirectResponse
    {
        abort_unless($this->mentors->mentors($request->user(), $student), 404);
        $d = $request->validate(['reason' => ['required', 'string']]);
        Mentors::refer($request->user(), $student, $d['reason'], 'mentor');

        return back()->with('success', 'The counsellor team has been told. They reach out to the student; you will not see what is said.');
    }

    /** Sprint 23E: an alumni mentor accepts or declines a student's request. */
    public function answerAlumni(Request $request, AlumniRequest $alumniRequest, Alumni $alumni): RedirectResponse
    {
        $d = $request->validate(['accept' => ['required', 'boolean']]);
        $alumni->answer($request->user(), $alumniRequest, (bool) $d['accept']);

        return back()->with('success', $d['accept'] ? 'You are their mentor now. Say hello with a cheer or a note.' : 'Declined. They can choose another mentor.');
    }
}
