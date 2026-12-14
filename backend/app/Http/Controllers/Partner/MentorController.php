<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\MentorAssignment;
use App\Models\Student;
use App\Models\User;
use App\Services\College\Mentors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10C: the college gives each mentor a caseload from its batches. The college does not see mentors' notes or check-ins. */
class MentorController extends Controller
{
    public function __construct(private readonly Mentors $mentors) {}

    private function mentorList(int $pid)
    {
        return User::query()->where('partner_id', $pid)->orderBy('name')->get()->filter->isMentor()->values();
    }

    public function index(Request $request): Response
    {
        $pid = $request->user()->partner_id;
        $ids = Mentors::collegeStudentIds($pid);
        $mentors = $this->mentorList($pid);
        $current = MentorAssignment::query()->whereIn('student_id', $ids)->whereNull('ended_at')->whereIn('mentor_id', $mentors->pluck('id'))->pluck('mentor_id', 'student_id');

        return Inertia::render('partner/mentors', [
            'caseload' => Mentors::caseload(),
            'mentors' => $mentors->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name, 'students' => $current->filter(fn ($id) => $id === $m->id)->count()]),
            'students' => Student::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->name ?: 'Student', 'mentor_id' => $current[$s->id] ?? null]),
        ]);
    }

    public function shareOut(Request $request): RedirectResponse
    {
        $n = $this->mentors->shareOut($request->user()->partner, $request->user());

        return back()->with('success', $n ? "{$n} students given a mentor." : 'Everyone already has a mentor, or the mentors are full.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $pid = $request->user()->partner_id;
        $d = $request->validate(['student_id' => ['required', 'integer'], 'mentor_id' => ['nullable', 'integer']]);
        abort_unless(in_array((int) $d['student_id'], Mentors::collegeStudentIds($pid), true), 404);
        $mentor = $d['mentor_id'] ? $this->mentorList($pid)->firstWhere('id', (int) $d['mentor_id']) ?? abort(422) : null;
        $this->mentors->assign(Student::query()->findOrFail($d['student_id']), $mentor, $request->user(), $pid);

        return back()->with('success', 'Mentor updated.');
    }
}
