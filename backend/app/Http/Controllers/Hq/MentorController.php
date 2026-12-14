<?php

namespace App\Http\Controllers\Hq;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\MentorAssignment;
use App\Models\MentorRequest;
use App\Models\User;
use App\Services\College\Mentors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10F: MVA's own mentors, for students without a college mentor who asked for one. */
class MentorController extends Controller
{
    public function __construct(private readonly Mentors $mentors) {}

    private function mvaMentors()
    {
        return User::query()->where('role', PortalRole::Mentor->value)->whereNull('partner_id')->orderBy('name')->get();
    }

    public function index(Request $request): Response
    {
        $mentors = $this->mvaMentors();
        $loads = MentorAssignment::query()->whereIn('mentor_id', $mentors->pluck('id'))->whereNull('ended_at')->selectRaw('mentor_id, count(*) n')->groupBy('mentor_id')->pluck('n', 'mentor_id');

        return Inertia::render('hq/mentors', [
            'on' => Mentors::mvaOn(), 'caseload' => Mentors::caseload(), 'link' => $request->session()->get('team.link'),
            'mentors' => $mentors->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'students' => (int) ($loads[$m->id] ?? 0)]),
            'requests' => MentorRequest::query()->with('student.profile')->where('status', 'open')->oldest()->limit(300)->get()
                ->map(fn (MentorRequest $r) => ['id' => $r->id, 'name' => $r->student?->name ?: 'Student', 'exam' => $r->student?->profile?->exam_choice,
                    'state' => $r->student?->profile?->state, 'at' => $r->created_at->timezone('Asia/Kolkata')->format('d M')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')]]);
        $u = User::query()->create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => Str::random(48)]);
        $u->forceFill(['role' => PortalRole::Mentor->value, 'email_verified_at' => now()])->save();
        $url = route('password.reset', ['token' => Password::broker()->createToken($u), 'email' => $u->email]);

        return back()->with('team.link', ['name' => $u->name, 'url' => $url])->with('success', "{$u->name} added as an MVA mentor. Send them the link to set a password.");
    }

    public function assign(Request $request, MentorRequest $mentorRequest): RedirectResponse
    {
        abort_unless($mentorRequest->status === 'open', 409);
        $d = $request->validate(['mentor_id' => ['required', 'integer']]);
        $mentor = $this->mvaMentors()->firstWhere('id', $d['mentor_id']) ?? abort(422);
        $this->mentors->assign($mentorRequest->student, $mentor, $request->user(), null);
        $mentorRequest->update(['status' => 'assigned', 'handled_by' => $request->user()->id]);

        return back()->with('success', "{$mentorRequest->student->name} now has {$mentor->name} as their mentor.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === PortalRole::Mentor && $user->partner_id === null, 404);
        MentorAssignment::query()->where('mentor_id', $user->id)->whereNull('ended_at')->get()->each(function (MentorAssignment $a) {
            $a->update(['ended_at' => now()]);
            MentorRequest::query()->create(['student_id' => $a->student_id]); // back in the queue for a new mentor
        });
        $user->forceFill(['role' => null, 'password' => Str::random(48), 'remember_token' => null])->save();

        return back()->with('success', "{$user->name} can no longer sign in; their students are back in the queue.");
    }
}
