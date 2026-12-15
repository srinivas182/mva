<?php

namespace App\Services\Wellbeing;

use App\Enums\PortalRole;
use App\Models\AuditLog;
use App\Models\CounsellingMessage;
use App\Models\CounsellingSession;
use App\Models\CounsellorProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 12D: booking a counsellor. Students pick a 30-minute slot (phone, video or chat) inside
 * call-back hours; two sessions a month are included with every plan (an HQ setting), so money
 * never stands between a student and help. A missed session gets a kind check-in, never a penalty,
 * and does not count. Crisis support never needs a booking.
 */
class Sessions
{
    public const MODES = ['phone' => 'Phone call', 'video' => 'Video call', 'chat' => 'Chat'];

    public const MINUTES = 30;

    public function __construct(private readonly Push $push) {}

    /** @return Collection<int, User> counsellors HQ has checked */
    private function counsellors(): Collection
    {
        return User::query()->where('role', PortalRole::Counsellor->value)
            ->whereIn('id', CounsellorProfile::query()->whereNotNull('verified_at')->pluck('user_id'))->with('counsellorProfile')->get();
    }

    public function used(Student $student): int
    {
        $from = CarbonImmutable::now('Asia/Kolkata')->startOfMonth()->utc();

        return CounsellingSession::query()->where('student_id', $student->id)->whereIn('status', ['booked', 'done'])
            ->whereBetween('starts_at', [$from, $from->addMonth()])->count();
    }

    public function allowance(Student $student): array
    {
        $per = (int) Safety::settings()['sessions_per_month'];

        return ['per_month' => $per, 'left' => max(0, $per - $this->used($student))];
    }

    /** Free 30-minute slots in the next $days days, inside call-back hours and each counsellor's availability. */
    public function slots(int $days = 7): array
    {
        $s = Safety::settings();
        $now = CarbonImmutable::now('Asia/Kolkata');
        $booked = CounsellingSession::query()->where('status', 'booked')->where('starts_at', '>=', now())->get(['counsellor_id', 'starts_at'])
            ->map(fn ($x) => $x->counsellor_id.'|'.$x->starts_at->timezone('Asia/Kolkata')->format('Y-m-d H:i'))->flip();
        $avail = DB::table('counsellor_availability')->whereIn('counsellor_id', $this->counsellors()->pluck('id'))->get()->groupBy('weekday');
        $names = $this->counsellors()->mapWithKeys(fn (User $u) => [$u->id => ['name' => $u->name, 'languages' => $u->counsellorProfile->languages ?? []]]);
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $now->startOfDay()->addDays($i);
            foreach ($avail->get($day->dayOfWeekIso, collect()) as $a) {
                $from = max($a->start_time, $s['hours_start']);
                $to = min($a->end_time, $s['hours_end']);
                for ($t = $day->setTimeFromTimeString($from); $t->addMinutes(self::MINUTES)->format('H:i') <= $to && $t->format('Y-m-d') === $day->format('Y-m-d'); $t = $t->addMinutes(self::MINUTES)) {
                    if ($t->lt($now->addHour()) || isset($booked[$a->counsellor_id.'|'.$t->format('Y-m-d H:i')])) {
                        continue;
                    }
                    $out[] = ['starts_at' => $t->toIso8601String(), 'counsellor_id' => $a->counsellor_id] + $names[$a->counsellor_id];
                }
            }
        }
        usort($out, fn ($a, $b) => strcmp($a['starts_at'], $b['starts_at']));

        return array_slice($out, 0, 80);
    }

    private function slotFree(int $counsellorId, CarbonImmutable $at, ?int $except = null): bool
    {
        return collect($this->slots(14))->contains(fn ($x) => $x['counsellor_id'] === $counsellorId && CarbonImmutable::parse($x['starts_at'])->eq($at))
            && ! CounsellingSession::query()->where('counsellor_id', $counsellorId)->where('status', 'booked')->where('starts_at', $at->utc())
                ->when($except, fn ($q) => $q->where('id', '!=', $except))->exists();
    }

    public function book(Student $student, string $startsAt, int $counsellorId, string $mode): CounsellingSession
    {
        abort_unless(isset(self::MODES[$mode]), 422);
        if ($this->allowance($student)['left'] < 1) {
            throw ValidationException::withMessages(['starts_at' => 'You have used this month\'s sessions. If you need help now, ask a counsellor to call you, or call Tele-MANAS on 14416 (free, any time).']);
        }
        if (CounsellingSession::query()->where('student_id', $student->id)->where('status', 'booked')->where('starts_at', '>', now())->count() >= 2) {
            throw ValidationException::withMessages(['starts_at' => 'You already have sessions booked. Change one of those instead.']);
        }
        $at = CarbonImmutable::parse($startsAt)->setTimezone('Asia/Kolkata');
        if (! $this->slotFree($counsellorId, $at)) {
            throw ValidationException::withMessages(['starts_at' => 'That time was just taken. Choose another.']);
        }
        $s = CounsellingSession::query()->create(['student_id' => $student->id, 'counsellor_id' => $counsellorId, 'starts_at' => $at->utc(), 'minutes' => self::MINUTES,
            'mode' => $mode, 'status' => 'booked', 'video_url' => $mode === 'video' ? 'https://meet.jit.si/mva-'.Str::lower(Str::random(20)) : null]);
        AuditLog::record('session.booked', $s, ['mode' => $mode], 'student', $student->id);

        return $s;
    }

    public function reschedule(Student $student, CounsellingSession $s, string $startsAt, int $counsellorId): CounsellingSession
    {
        abort_unless($s->student_id === $student->id && $s->status === 'booked' && $s->starts_at->isFuture(), 404);
        $at = CarbonImmutable::parse($startsAt)->setTimezone('Asia/Kolkata');
        if (! $this->slotFree($counsellorId, $at, $s->id)) {
            throw ValidationException::withMessages(['starts_at' => 'That time was just taken. Choose another.']);
        }
        $s->update(['starts_at' => $at->utc(), 'counsellor_id' => $counsellorId, 'reminded_at' => null, 'reschedules' => $s->reschedules + 1]);

        return $s;
    }

    public function cancel(CounsellingSession $s, string $by): void
    {
        abort_unless($s->status === 'booked', 409);
        $s->update(['status' => 'cancelled', 'cancelled_by' => $by]);
        if ($by === 'counsellor') {
            $this->push->toStudent($s->student, __('sessions.title'), __('sessions.cancelled_by_counsellor'), ['session_id' => $s->id], 'tips', true);
        }
    }

    /** The counsellor records how it went. A missed session gets a kind check-in and does not count. */
    public function finish(CounsellingSession $s, string $status): void
    {
        abort_unless($s->status === 'booked' && in_array($status, ['done', 'missed'], true), 409);
        $s->update(['status' => $status]);
        if ($status === 'missed') {
            $this->push->toStudent($s->student, __('sessions.title'), __('sessions.missed'), ['session_id' => $s->id], 'tips');
        }
    }

    /** Every few minutes: a reminder about an hour before (urgent, so quiet hours do not hide it). */
    public function remind(): int
    {
        $due = CounsellingSession::query()->with('student')->where('status', 'booked')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addMinutes(65)])->get();
        foreach ($due as $s) {
            $time = $s->starts_at->timezone('Asia/Kolkata')->format('g:i a');
            $this->push->toStudent($s->student, __('sessions.title'), __('sessions.reminder', ['time' => $time, 'mode' => strtolower(self::MODES[$s->mode])]), ['session_id' => $s->id], 'tips', true);
            $s->update(['reminded_at' => now()]);
        }

        return $due->count();
    }

    private function row(CounsellingSession $s): array
    {
        return ['id' => $s->id, 'starts_at' => $s->starts_at->toIso8601String(), 'when' => $s->starts_at->timezone('Asia/Kolkata')->format('D d M, g:i a'),
            'mode' => $s->mode, 'status' => $s->status, 'counsellor' => (string) $s->counsellor?->name, 'video_url' => $s->video_url,
            'chat_open' => $s->chatOpen()];
    }

    public function forStudent(Student $student): array
    {
        $all = CounsellingSession::query()->with('counsellor:id,name')->where('student_id', $student->id)->latest('starts_at')->limit(20)->get();

        return [
            'allowance' => $this->allowance($student),
            'upcoming' => $all->where('status', 'booked')->sortBy('starts_at')->values()->map(fn ($s) => $this->row($s))->all(),
            'past' => $all->whereIn('status', ['done', 'missed'])->values()->map(fn ($s) => $this->row($s))->all(),
            'modes' => self::MODES,
        ];
    }

    public function forCounsellorToday(User $u): array
    {
        $from = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->utc();

        return CounsellingSession::query()->with('student:id,name')->where('counsellor_id', $u->id)->where('status', 'booked')
            ->whereBetween('starts_at', [$from, $from->addDays(2)])->orderBy('starts_at')->get()
            ->map(fn (CounsellingSession $s) => $this->row($s) + ['student_id' => $s->student_id, 'name' => trim(strtok((string) $s->student?->name, ' ') ?: '') ?: 'Student'])->all();
    }

    public function forStudentRecord(Student $student): array
    {
        return CounsellingSession::query()->with('counsellor:id,name')->where('student_id', $student->id)->latest('starts_at')->limit(20)->get()
            ->map(fn (CounsellingSession $s) => $this->row($s) + ['counsellor_full' => $s->counsellor?->name])->all();
    }

    // ---- Chat sessions ----

    public function messages(CounsellingSession $s): array
    {
        return $s->messages()->orderBy('id')->get()->map(fn (CounsellingMessage $m) => ['id' => $m->id, 'from' => $m->from, 'text' => $m->text,
            'at' => $m->created_at->timezone('Asia/Kolkata')->format('g:i a')])->all();
    }

    public function say(CounsellingSession $s, string $from, string $text): void
    {
        abort_unless($s->chatOpen(), 409, 'The chat opens 5 minutes before your session.');
        CounsellingMessage::query()->create(['counselling_session_id' => $s->id, 'from' => $from, 'text' => trim($text)]);
        if ($from === 'student' && Safety::assess($text) === 'crisis') {
            app(Crisis::class)->raise($s->student, 'session', 'crisis', [$text]);
        }
    }
}
