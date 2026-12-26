<?php

namespace App\Http\Controllers\Hq;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\AlumniProfile;
use App\Models\AuditLog;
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
            'mentors' => $mentors->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'students' => (int) ($loads[$m->id] ?? 0),
                // Sprint 23E: alumni mentors and whether HQ has checked them.
                'alumni' => ($a = AlumniProfile::query()->where('user_id', $m->id)->first()) ? ['district' => $a->district, 'now_studying' => $a->now_studying, 'exam' => $a->exam,
                    'exam_year' => $a->exam_year, 'verified' => (bool) $a->verified_at, 'active' => $a->active] : null]),
            'requests' => MentorRequest::query()->with('student.profile')->where('status', 'open')->oldest()->limit(300)->get()
                ->map(fn (MentorRequest $r) => ['id' => $r->id, 'name' => $r->student?->name ?: 'Student', 'exam' => $r->student?->profile?->exam_choice,
                    'state' => $r->student?->profile?->state, 'at' => $r->created_at->timezone('Asia/Kolkata')->format('d M')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
            // Sprint 23E: an alumni mentor (a past MVA student) from a district.
            'alumni' => ['boolean'],
            'district' => ['required_if:alumni,true', 'nullable', 'string', 'max:60'],
            'now_studying' => ['required_if:alumni,true', 'nullable', 'string', 'max:160'],
            'exam' => ['required_if:alumni,true', 'nullable', Rule::in(['neet', 'jee'])],
            'exam_year' => ['required_if:alumni,true', 'nullable', 'integer', 'between:2020,2040'],
            'languages' => ['nullable', 'array'], 'languages.*' => ['string', 'max:20'],
            'story' => ['nullable', 'string', 'max:400'],
        ]);
        $u = User::query()->create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => Str::random(48)]);
        $u->forceFill(['role' => PortalRole::Mentor->value, 'email_verified_at' => now()])->save();
        if ($request->boolean('alumni')) {
            AlumniProfile::query()->create(['user_id' => $u->id, 'district' => $d['district'], 'now_studying' => $d['now_studying'], 'exam' => $d['exam'],
                'exam_year' => $d['exam_year'], 'languages' => $d['languages'] ?? ['Kannada', 'English'], 'story' => $d['story'] ?? null]);
        }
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

    /** Sprint 23E: HQ checks an alumni mentor (identity and past MVA account) before students can see them. */
    public function verifyAlumni(Request $request, User $user): RedirectResponse
    {
        $a = AlumniProfile::query()->where('user_id', $user->id)->firstOrFail();
        $d = $request->validate(['verified' => ['required', 'boolean'], 'active' => ['required', 'boolean']]);
        $a->update(['verified_at' => $d['verified'] ? ($a->verified_at ?? now()) : null, 'verified_by' => $d['verified'] ? $request->user()->id : null, 'active' => $d['active']]);
        AuditLog::record('alumni.verified', $a, $d, 'user', $request->user()->id);

        return back()->with('success', $d['verified'] ? "{$user->name} is checked and visible to students." : "{$user->name} is hidden from students.");
    }
}
