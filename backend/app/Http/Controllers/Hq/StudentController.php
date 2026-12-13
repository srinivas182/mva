<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentDevice;
use App\Services\Identity\DeviceService;
use App\Services\Identity\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ student support: find a student by number, see devices and consent, unlock a new phone,
 * sign out everywhere, pause an account. Learning data is not shown here.
 */
class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $students = Student::query()
            ->when($q !== '', function ($query) use ($q) {
                $phone = Phone::normalise($q);
                $digits = preg_replace('/\D+/', '', $q);
                $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                    ->when($phone, fn ($w) => $w->orWhere('phone', $phone))
                    ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', "%{$digits}")));
            })
            ->latest()->paginate(25)->withQueryString();

        return Inertia::render('hq/students/index', [
            'q' => $q,
            'students' => $students->through(fn (Student $s) => [
                'id' => $s->id, 'name' => $s->name, 'phone' => Phone::mask($s->phone), 'status' => $s->status,
                'consent_state' => $s->consent_state, 'joined' => $s->created_at->format('d M Y'), 'last_seen' => $s->last_seen_at?->diffForHumans(),
            ]),
            'counts' => [
                'total' => Student::count(), 'active_7d' => Student::where('last_seen_at', '>=', now()->subDays(7))->count(),
                'parent_pending' => Student::where('consent_state', 'parent_pending')->count(),
            ],
        ]);
    }

    public function show(Student $student, DeviceService $devices): Response
    {
        return Inertia::render('hq/students/show', [
            'student' => [
                'id' => $student->id, 'name' => $student->name, 'phone' => Phone::mask($student->phone), 'status' => $student->status,
                'consent_state' => $student->consent_state, 'minor' => $student->isMinor(), 'joined' => $student->created_at->format('d M Y H:i'),
                'last_seen' => $student->last_seen_at?->format('d M Y H:i'), 'switches_left' => $devices->switchesLeft($student),
            ],
            'devices' => $student->devices()->latest('id')->get()->map(fn (StudentDevice $d) => [
                'id' => $d->id, 'kind' => $d->kind, 'platform' => $d->platform, 'model' => $d->model, 'app_version' => $d->app_version,
                'bound_at' => $d->bound_at->format('d M Y H:i'), 'last_seen' => $d->last_seen_at?->format('d M Y H:i'),
                'revoked_at' => $d->revoked_at?->format('d M Y H:i'), 'revoked_reason' => $d->revoked_reason,
            ]),
            'consents' => $student->consents()->latest('id')->get()->map(fn ($c) => [
                'id' => $c->id, 'given_by' => $c->given_by, 'status' => $c->status, 'notice' => $c->notice_version, 'method' => $c->method,
                'parent' => $c->parent_phone ? Phone::mask($c->parent_phone) : null, 'parent_name' => $c->parent_name, 'relation' => $c->relation,
                'granted_at' => $c->granted_at?->format('d M Y H:i'), 'withdrawn_at' => $c->withdrawn_at?->format('d M Y H:i'),
            ]),
            'audit' => AuditLog::query()->where('subject_type', 'Student')->where('subject_id', $student->id)->latest('id')->limit(40)->get()
                ->map(fn (AuditLog $a) => ['id' => $a->id, 'action' => $a->action, 'actor' => $a->actor_type, 'meta' => $a->meta, 'at' => $a->created_at?->format('d M Y H:i')]),
        ]);
    }

    public function unlockPhone(Request $request, Student $student, DeviceService $devices): RedirectResponse
    {
        $devices->unlockNewPhone($student, $request->user()->id);

        return back()->with('success', 'The current phone is signed out. The student can now sign in on a new phone.');
    }

    public function signOut(Request $request, Student $student, DeviceService $devices): RedirectResponse
    {
        $devices->signOutEverywhere($student, 'user', $request->user()->id);

        return back()->with('success', 'Signed out on every device.');
    }

    public function suspend(Request $request, Student $student, DeviceService $devices): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required_if_accepted:pause', 'nullable', 'string', 'max:300'], 'pause' => ['required', 'boolean']]);
        if ($data['pause']) {
            $student->update(['status' => 'suspended']);
            $devices->signOutEverywhere($student, 'user', $request->user()->id);
        } else {
            $student->update(['status' => $student->consent_state === 'withdrawn' ? 'consent_withdrawn' : 'active']);
        }
        AuditLog::record($data['pause'] ? 'student.suspended' : 'student.resumed', $student, array_filter(['reason' => $data['reason'] ?? null]), 'user', $request->user()->id);

        return back()->with('success', $data['pause'] ? 'Account paused.' : 'Account resumed.');
    }
}
