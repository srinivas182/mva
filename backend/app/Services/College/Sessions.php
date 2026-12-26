<?php

namespace App\Services\College;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\CollegeSession;
use App\Models\SessionDoubt;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 23B: sessions by the college's own staff. A lecturer plans a common session for the
 * batch, a one-on-one with a student who needs it, or a live doubt session on their own Meet or
 * Zoom link (no MVA video cost). The plan opens with the batch's weak chapters and traps. Students
 * send doubts before; each is answered and kept. A one-on-one is seen only by that student.
 */
class Sessions
{
    /** Video links must be the lecturer's own Meet, Zoom or Teams meeting. */
    public const LINK_HOSTS = ['meet.google.com', 'zoom.us', 'teams.microsoft.com', 'teams.live.com'];

    public function __construct(private readonly Faculty $faculty, private readonly Push $push) {}

    /** What the batch is weak in right now, for the top of a session plan. */
    public function focus(User $lecturer, Batch $batch, ?Student $student = null): array
    {
        $home = $this->faculty->home($lecturer, $batch);
        $ids = $student ? [$student->id] : $batch->activeStudentIds();
        $units = $this->faculty->units($lecturer, $batch)->pluck('id')->all();
        // "Weak" = students still learning the chapter or needing a refresh (never-started chapters are not weak yet).
        $weak = collect($home['heatmap'] ?? [])->map(fn ($r) => $r + ['weak' => ($r['states']['learning'] ?? 0) + ($r['states']['needs_refresh'] ?? 0)])
            ->filter(fn ($r) => $r['weak'] > 0)->sortByDesc('weak')->take(4)
            ->map(fn ($r) => ['unit_id' => $r['unit_id'], 'title' => $r['title'], 'students' => $r['weak']])->values()->all();
        $traps = collect($this->faculty->mostMissed($ids, $units, now()->subDays(21), 4))
            ->map(fn ($m) => ['stem' => mb_strimwidth($m['stem'], 0, 140, '…'), 'chapter' => $m['chapter'], 'tempting' => $m['tempting'], 'wrong' => $m['wrong'], 'tried' => $m['tried']])->all();

        return ['weak' => $weak, 'traps' => $traps];
    }

    public function create(User $lecturer, Batch $batch, array $d): CollegeSession
    {
        $student = null;
        if ($d['kind'] === 'one_on_one') {
            abort_unless(! empty($d['student_id']) && in_array((int) $d['student_id'], $batch->activeStudentIds(), true), 422, 'Choose a student from this batch.');
            $student = Student::query()->findOrFail($d['student_id']);
        }
        abort_if($d['kind'] === 'live_doubts' && empty($d['link']), 422, 'A live doubt session needs your Meet or Zoom link.');
        if (! empty($d['link'])) {
            $host = strtolower((string) parse_url($d['link'], PHP_URL_HOST));
            abort_unless(collect(self::LINK_HOSTS)->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h)), 422, 'Use your own Google Meet, Zoom or Teams link.');
        }
        $s = CollegeSession::query()->create([
            'batch_id' => $batch->id, 'lecturer_id' => $lecturer->id, 'student_id' => $student?->id, 'kind' => $d['kind'], 'title' => $d['title'],
            'starts_at' => CarbonImmutable::parse($d['starts_at'], 'Asia/Kolkata')->utc(), 'minutes' => (int) ($d['minutes'] ?? 45),
            'place' => $d['place'] ?? null, 'link' => $d['link'] ?? null, 'focus' => $this->focus($lecturer, $batch, $student),
        ]);
        AuditLog::record('college.session', $s, ['kind' => $s->kind], 'user', $lecturer->id);
        foreach ($this->audience($s) as $st) {
            $this->push->toStudent($st, __('college_sessions.push.new', ['title' => $s->title]), $this->when($s), ['screen' => 'sessions']);
        }

        return $s;
    }

    /** @return Collection<int, Student> */
    private function audience(CollegeSession $s): Collection
    {
        return Student::query()->with('profile')->whereIn('id', $s->student_id ? [$s->student_id] : $s->batch->activeStudentIds())->get();
    }

    private function when(CollegeSession $s): string
    {
        return $s->starts_at->timezone('Asia/Kolkata')->format('D j M, g:i a').($s->place ? ' · '.$s->place : ($s->link ? ' · online' : ''));
    }

    /** The student's upcoming and recent sessions (their batches' common ones and their own one-on-ones). */
    public function forStudent(Student $student): array
    {
        $batches = BatchStudent::query()->where('student_id', $student->id)->where('status', 'active')->pluck('batch_id');

        return CollegeSession::query()->with(['batch:id,name', 'lecturer:id,name'])->whereIn('batch_id', $batches)->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNull('student_id')->orWhere('student_id', $student->id))
            ->where('starts_at', '>=', now()->subDays(7))->orderBy('starts_at')->limit(20)->get()
            ->map(fn (CollegeSession $s) => [
                'id' => $s->id, 'kind' => $s->kind, 'title' => $s->title, 'batch' => $s->batch?->name, 'lecturer' => $s->lecturer?->name,
                'starts_at' => $s->starts_at->toIso8601String(), 'minutes' => $s->minutes, 'place' => $s->place,
                'link' => $s->link && $s->starts_at->subMinutes(30)->lte(now()) && $s->starts_at->addMinutes($s->minutes)->gte(now()) ? $s->link : null,
                'has_link' => (bool) $s->link, 'status' => $s->status, 'past' => $s->starts_at->addMinutes($s->minutes)->lt(now()),
                'focus' => collect($s->focus['weak'] ?? [])->pluck('title')->all(),
                'doubts' => SessionDoubt::query()->where('college_session_id', $s->id)->where('student_id', $student->id)->get(['id', 'text', 'answer', 'answered_at']),
            ])->values()->all();
    }

    public function ask(Student $student, CollegeSession $s, string $text): SessionDoubt
    {
        $allowed = BatchStudent::query()->where('batch_id', $s->batch_id)->where('student_id', $student->id)->where('status', 'active')->exists()
            && (! $s->student_id || $s->student_id === $student->id);
        abort_unless($allowed && $s->status !== 'cancelled', 404);
        abort_if(SessionDoubt::query()->where('college_session_id', $s->id)->where('student_id', $student->id)->count() >= 3, 422, __('college_sessions.too_many'));

        return SessionDoubt::query()->create(['college_session_id' => $s->id, 'student_id' => $student->id, 'text' => trim($text)]);
    }

    /** The lecturer's sessions for a batch, newest first, with the doubts waiting. */
    public function forLecturer(User $lecturer, Batch $batch): array
    {
        return [
            'focus' => $this->focus($lecturer, $batch),
            'students' => Student::query()->whereIn('id', $batch->activeStudentIds())->orderBy('name')->get(['id', 'name']),
            'sessions' => CollegeSession::query()->where('batch_id', $batch->id)->where('lecturer_id', $lecturer->id)->orderByDesc('starts_at')->limit(15)->get()
                ->map(fn (CollegeSession $s) => [
                    'id' => $s->id, 'kind' => $s->kind, 'title' => $s->title, 'when' => $this->when($s), 'status' => $s->status, 'link' => $s->link, 'notes' => $s->notes,
                    'student' => $s->student_id ? Student::query()->whereKey($s->student_id)->value('name') : null,
                    'focus' => $s->focus,
                    'doubts' => SessionDoubt::query()->where('college_session_id', $s->id)->orderBy('id')->get()->map(fn (SessionDoubt $d) => [
                        'id' => $d->id, 'student' => Student::query()->whereKey($d->student_id)->value('name'), 'text' => $d->text, 'answer' => $d->answer,
                    ]),
                ])->all(),
        ];
    }

    public function answer(User $lecturer, SessionDoubt $doubt, string $text): void
    {
        $s = CollegeSession::query()->findOrFail($doubt->college_session_id);
        abort_unless($s->lecturer_id === $lecturer->id, 404);
        $doubt->update(['answer' => trim($text), 'answered_at' => now()]);
        if ($st = Student::query()->with('profile')->find($doubt->student_id)) {
            $this->push->toStudent($st, __('college_sessions.push.answered', ['title' => $s->title]), mb_strimwidth(trim($text), 0, 120, '…'), ['screen' => 'sessions']);
        }
    }

    public function finish(User $lecturer, CollegeSession $s, string $status, ?string $notes): void
    {
        abort_unless($s->lecturer_id === $lecturer->id, 404);
        $s->update(['status' => $status, 'notes' => $notes]);
        if ($status === 'cancelled') {
            foreach ($this->audience($s) as $st) {
                $this->push->toStudent($st, __('college_sessions.push.cancelled', ['title' => $s->title]), $this->when($s), ['screen' => 'sessions']);
            }
        }
    }

    /** Every few minutes: a reminder 30 minutes before a session starts. */
    public function remind(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $n = 0;
        foreach (CollegeSession::query()->with('batch')->where('status', 'scheduled')->where('reminded', false)
            ->whereBetween('starts_at', [$now->utc(), $now->utc()->addMinutes(30)])->get() as $s) {
            foreach ($this->audience($s) as $st) {
                $this->push->toStudent($st, __('college_sessions.push.soon', ['title' => $s->title]), $this->when($s), ['screen' => 'sessions']);
                $n++;
            }
            $s->update(['reminded' => true]);
        }

        return $n;
    }
}
