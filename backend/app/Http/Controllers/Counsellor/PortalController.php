<?php

namespace App\Http\Controllers\Counsellor;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\CounsellingSession;
use App\Models\CounsellorNote;
use App\Models\CounsellorReferral;
use App\Models\CrisisFlag;
use App\Models\SaathiMessage;
use App\Models\Student;
use App\Models\WellbeingCheckin;
use App\Services\Wellbeing\Calls;
use App\Services\Wellbeing\Safety;
use App\Services\Wellbeing\Sessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sprint 12C: the counsellor portal. Crisis queue with a response time, referrals from mentors and
 * lecturers (reason only), follow-ups and bookings, and each student's private record. Notes are
 * encrypted and only counsellors see them; nothing goes back to the college, parents or sponsors,
 * except that a counsellor may contact a parent in a safety emergency (always logged).
 */
class PortalController extends Controller
{
    public const OUTCOMES = ['reached' => 'Reached and talked', 'safe_plan' => 'Made a safety plan together', 'referred_emergency' => 'Referred to emergency services (112) or Tele-MANAS',
        'parent_contacted' => 'Parent or guardian contacted (emergency)', 'no_answer' => 'No answer after three tries', 'other' => 'Other'];

    private static function first(Student $s): string
    {
        return trim(strtok((string) $s->name, ' ') ?: '') ?: 'Student';
    }

    public function index(Request $request): Response
    {
        $me = $request->user();
        $flags = CrisisFlag::query()->with('student', 'counsellor:id,name')->whereIn('status', ['open', 'acknowledged'])
            ->orderByRaw("case level when 'crisis' then 0 else 1 end")->orderBy('due_at')->get();

        return Inertia::render('counsellor/index', [
            'me' => ['on_duty' => (bool) $me->counsellorProfile->on_duty, 'overnight' => (bool) $me->counsellorProfile->overnight],
            'in_hours' => Safety::inHours(), 'settings' => Safety::settings(),
            'flags' => $flags->map(fn (CrisisFlag $f) => ['id' => $f->id, 'student_id' => $f->student_id, 'name' => self::first($f->student), 'level' => $f->level,
                'source' => $f->source, 'status' => $f->status, 'by' => $f->counsellor?->name, 'mine' => $f->counsellor_id === $me->id,
                'waiting' => $f->created_at->diffForHumans(null, true), 'overdue' => $f->status === 'open' && $f->due_at?->isPast(),
                'due' => $f->due_at?->timezone('Asia/Kolkata')->format('g:i a')]),
            'referrals' => CounsellorReferral::query()->with('student', 'referrer.partner')->whereIn('status', ['open', 'picked_up'])->oldest()->limit(100)->get()
                ->map(fn (CounsellorReferral $r) => ['id' => $r->id, 'student_id' => $r->student_id, 'name' => self::first($r->student),
                    'reason' => CounsellorReferral::REASONS[$r->reason] ?? $r->reason, 'from' => $r->referrer_role, 'college' => $r->referrer?->partner?->name ?? 'Mayura Virtual Academy',
                    'status' => $r->status, 'at' => $r->created_at->timezone('Asia/Kolkata')->format('d M')]),
            'follow_ups' => CounsellorNote::query()->with('counsellor:id,name')->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', now('Asia/Kolkata')->toDateString())
                ->latest('follow_up_on')->limit(50)->get()->unique('student_id')->values()
                ->map(fn (CounsellorNote $n) => ['student_id' => $n->student_id, 'on' => $n->follow_up_on->format('d M'), 'by' => $n->counsellor?->name]),
            'sessions' => app(Sessions::class)->forCounsellorToday($me),
        ]);
    }

    public function duty(Request $request): RedirectResponse
    {
        $d = $request->validate(['on_duty' => ['required', 'boolean'], 'overnight' => ['required', 'boolean']]);
        $request->user()->counsellorProfile->update($d);

        return back()->with('success', $d['on_duty'] ? 'You are on duty: crisis alerts come to you.' : 'You are off duty.');
    }

    public function acknowledge(Request $request, CrisisFlag $flag): RedirectResponse
    {
        abort_unless(in_array($flag->status, ['open', 'acknowledged'], true), 409);
        $flag->update(['status' => 'acknowledged', 'counsellor_id' => $request->user()->id, 'acknowledged_at' => $flag->acknowledged_at ?? now()]);
        AuditLog::record('crisis.acknowledged', $flag, [], 'user', $request->user()->id);

        return redirect()->route('counsellor.student', $flag->student_id)->with('success', 'You have it. Call the student now.');
    }

    public function student(Request $request, Student $student): Response
    {
        AuditLog::record('counsellor.viewed', $student, [], 'user', $request->user()->id);
        $shared = WellbeingCheckin::query()->where('student_id', $student->id)->where('shared', true)->exists();
        $consent = Consent::query()->where('student_id', $student->id)->where('given_by', 'parent')->latest('id')->first();

        return Inertia::render('counsellor/student', [
            'student' => ['id' => $student->id, 'name' => $student->name ?: 'Student', 'minor' => $student->isMinor(),
                'phone' => '••••'.substr((string) $student->phone, -4), 'has_parent' => (bool) $consent?->parent_phone,
                'exam' => $student->profile?->exam_choice, 'state' => $student->profile?->state],
            'flags' => CrisisFlag::query()->with('counsellor:id,name')->where('student_id', $student->id)->latest('id')->limit(20)->get()->map(fn (CrisisFlag $f) => [
                'id' => $f->id, 'level' => $f->level, 'source' => $f->source, 'status' => $f->status, 'excerpt' => (array) $f->excerpt, 'by' => $f->counsellor?->name,
                'outcome' => self::OUTCOMES[$f->outcome] ?? null, 'at' => $f->created_at->timezone('Asia/Kolkata')->format('d M, g:i a'),
                'parent_contacted' => $f->parent_contacted_at?->timezone('Asia/Kolkata')->format('d M, g:i a')]),
            'saathi' => SaathiMessage::query()->where('student_id', $student->id)->where('flagged', true)->latest('id')->limit(20)->get()
                ->map(fn (SaathiMessage $m) => ['role' => $m->role, 'text' => $m->text, 'at' => $m->created_at->timezone('Asia/Kolkata')->format('d M, g:i a')]),
            'checkins' => $shared ? WellbeingCheckin::query()->where('student_id', $student->id)->latest('day')->limit(28)->get()
                ->map(fn (WellbeingCheckin $c) => ['day' => $c->day->format('d M'), 'mood' => $c->mood, 'energy' => $c->energy, 'sleep' => $c->sleep]) : null,
            'notes' => CounsellorNote::query()->with('counsellor:id,name')->where('student_id', $student->id)->latest('id')->limit(50)->get()
                ->map(fn (CounsellorNote $n) => ['text' => $n->text, 'by' => $n->counsellor?->name, 'at' => $n->created_at->timezone('Asia/Kolkata')->format('d M Y'),
                    'follow_up' => $n->follow_up_on?->format('d M')]),
            'referrals' => CounsellorReferral::query()->where('student_id', $student->id)->latest('id')->get()
                ->map(fn (CounsellorReferral $r) => ['id' => $r->id, 'reason' => CounsellorReferral::REASONS[$r->reason] ?? $r->reason, 'status' => $r->status]),
            'sessions' => app(Sessions::class)->forStudentRecord($student),
            'outcomes' => self::OUTCOMES,
            'calls' => app(Calls::class)->connected(),
            'revealed' => session('revealed'),
        ]);
    }

    /** A masked call (Exotel), or, without it, the student's number shown to the counsellor (logged). */
    public function call(Request $request, Student $student, Calls $calls): RedirectResponse
    {
        $me = $request->user();
        if ($calls->connected()) {
            if (! $me->counsellorProfile->phone) {
                throw ValidationException::withMessages(['call' => 'Add your phone number in your profile (ask HQ) to use masked calls.']);
            }
            $sid = $calls->connect($me->counsellorProfile->phone, (string) $student->phone);
            AuditLog::record('counsellor.call', $student, ['sid' => $sid], 'user', $me->id);

            return back()->with('success', 'Your phone will ring now; answer it and you are connected to the student.');
        }
        AuditLog::record('counsellor.phone_viewed', $student, [], 'user', $me->id);

        return back()->with('revealed', ['label' => 'Student\'s number', 'phone' => (string) $student->phone]);
    }

    public function note(Request $request, Student $student): RedirectResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'max:4000'], 'follow_up_on' => ['nullable', 'date', 'after_or_equal:today'], 'crisis_flag_id' => ['nullable', 'integer']]);
        CounsellorNote::query()->create(['student_id' => $student->id, 'counsellor_id' => $request->user()->id, 'text' => $d['text'], 'follow_up_on' => $d['follow_up_on'] ?? null,
            'crisis_flag_id' => isset($d['crisis_flag_id']) ? CrisisFlag::query()->where('student_id', $student->id)->whereKey($d['crisis_flag_id'])->value('id') : null]);

        return back()->with('success', 'Note saved. Only counsellors can read it.');
    }

    public function close(Request $request, CrisisFlag $flag): RedirectResponse
    {
        $d = $request->validate(['outcome' => ['required', 'in:'.implode(',', array_keys(self::OUTCOMES))]]);
        abort_unless($flag->status !== 'closed', 409);
        $flag->update(['status' => 'closed', 'outcome' => $d['outcome'], 'closed_at' => now(), 'counsellor_id' => $flag->counsellor_id ?? $request->user()->id]);
        AuditLog::record('crisis.closed', $flag, ['outcome' => $d['outcome']], 'user', $request->user()->id);

        return back()->with('success', 'Closed. Add a follow-up date in a note if the student needs one.');
    }

    /**
     * A safety emergency: the parent or guardian may be contacted. Always for under-18s; for adults
     * only if the risk is imminent. The number is shown once and every use is logged.
     */
    public function parent(Request $request, CrisisFlag $flag): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300'], 'imminent' => ['sometimes', 'boolean']]);
        $student = $flag->student;
        abort_unless($flag->level === 'crisis', 403);
        if ($student->isMinor() === false && empty($d['imminent'])) {
            throw ValidationException::withMessages(['imminent' => 'For an adult student, a parent is contacted only when the risk is imminent.']);
        }
        $consent = Consent::query()->where('student_id', $student->id)->where('given_by', 'parent')->whereNotNull('parent_phone')->latest('id')->first();
        abort_unless($consent, 404, 'No parent or guardian number is on record. Call 112 if the student is in danger.');
        $flag->update(['parent_contacted_at' => now(), 'parent_reason' => $d['reason'], 'counsellor_id' => $flag->counsellor_id ?? $request->user()->id]);
        AuditLog::record('crisis.parent_contacted', $flag, ['reason' => $d['reason'], 'imminent' => (bool) ($d['imminent'] ?? false)], 'user', $request->user()->id);

        return back()->with('revealed', ['label' => trim(($consent->relation ?: 'Parent').' '.($consent->parent_name ?: '')), 'phone' => $consent->parent_phone]);
    }

    public function referral(Request $request, CounsellorReferral $referral): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:picked_up,closed']]);
        $referral->update(['status' => $d['status'], 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        AuditLog::record('counsellor.referral_'.$d['status'], $referral, [], 'user', $request->user()->id);

        return $d['status'] === 'picked_up' ? redirect()->route('counsellor.student', $referral->student_id) : back()->with('success', 'Referral closed.');
    }

    // ---- Sprint 12D: availability, sessions and chat ----

    public function availability(Request $request): Response
    {
        return Inertia::render('counsellor/availability', [
            'blocks' => DB::table('counsellor_availability')->where('counsellor_id', $request->user()->id)->orderBy('weekday')->orderBy('start_time')->get(['weekday', 'start_time', 'end_time']),
            'hours' => [Safety::settings()['hours_start'], Safety::settings()['hours_end']],
        ]);
    }

    public function saveAvailability(Request $request): RedirectResponse
    {
        $d = $request->validate(['blocks' => ['array', 'max:30'], 'blocks.*.weekday' => ['required', 'integer', 'between:1,7'],
            'blocks.*.start_time' => ['required', 'date_format:H:i'], 'blocks.*.end_time' => ['required', 'date_format:H:i']]);
        $rows = collect($d['blocks'] ?? [])->filter(fn ($b) => $b['end_time'] > $b['start_time'])->map(fn ($b) => $b + ['counsellor_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::transaction(function () use ($request, $rows) {
            DB::table('counsellor_availability')->where('counsellor_id', $request->user()->id)->delete();
            DB::table('counsellor_availability')->insert($rows->values()->all());
        });

        return back()->with('success', 'Your weekly hours are saved. Students can book them from now on.');
    }

    public function session(Request $request, CounsellingSession $session, Sessions $sessions): Response
    {
        return Inertia::render('counsellor/session', [
            'session' => ['id' => $session->id, 'student_id' => $session->student_id, 'name' => $session->student?->name, 'when' => $session->starts_at->timezone('Asia/Kolkata')->format('D d M, g:i a'),
                'mode' => $session->mode, 'status' => $session->status, 'video_url' => $session->video_url, 'chat_open' => $session->chatOpen(), 'mine' => $session->counsellor_id === $request->user()->id],
            'messages' => $session->mode === 'chat' ? $sessions->messages($session) : [],
        ]);
    }

    public function sessionAction(Request $request, CounsellingSession $session, Sessions $sessions): RedirectResponse
    {
        $d = $request->validate(['action' => ['required', 'in:done,missed,cancel']]);
        $d['action'] === 'cancel' ? $sessions->cancel($session, 'counsellor') : $sessions->finish($session, $d['action']);

        return back()->with('success', 'Session updated.');
    }

    public function chatSay(Request $request, CounsellingSession $session, Sessions $sessions): RedirectResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'max:1000']]);
        $sessions->say($session, 'counsellor', $d['text']);

        return back();
    }
}
