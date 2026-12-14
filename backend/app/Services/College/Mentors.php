<?php

namespace App\Services\College;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\BatchStudent;
use App\Models\BatchTest;
use App\Models\CounsellorReferral;
use App\Models\Exam;
use App\Models\MentorAssignment;
use App\Models\MentorCheckin;
use App\Models\MentorMessage;
use App\Models\MentorRequest;
use App\Models\Mistake;
use App\Models\Partner;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Mastery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 10C: mentors. A college gives each mentor a caseload of students from its batches (students
 * agreed to this when they joined); HQ's own MVA mentors get students who asked for one (Sprint 10F).
 * Mentors see learning only, never wellbeing; if worried they refer to the counsellor.
 */
class Mentors
{
    public const CARDS = [
        'steady' => 'Small steps every day add up. I can see you showing up. Keep going!',
        'comeback' => 'A slow week happens to everyone. Pick one short practice today and you are back on track.',
        'proud' => 'You put in real effort this week. Be proud of that.',
        'tough_chapter' => 'Tough chapters take time. Try a few easier questions, use a hint, then climb.',
        'test_ahead' => 'Your test is coming. You have prepared more than you think. Read each question slowly.',
        'rest' => 'Rest well tonight. A fresh mind learns faster tomorrow.',
    ];

    public const METRICS = ['practice_sessions' => 'practice sessions', 'tests' => 'tests', 'study_days' => 'days of study'];

    public function __construct(private readonly Faculty $faculty, private readonly Mastery $mastery) {}

    public static function caseload(): int
    {
        return max(1, min(200, (int) AppSetting::get('college.mentor_caseload', 30)));
    }

    /** Sprint 10F: HQ can switch MVA's own mentors on or off. */
    public static function mvaOn(): bool
    {
        return (bool) AppSetting::get('mentors.mva_on', true);
    }

    /** A student without a mentor asks for an MVA mentor; HQ assigns one. */
    public function request(Student $student): MentorRequest
    {
        abort_unless(self::mvaOn() && ! self::current($student), 409);

        return MentorRequest::query()->firstOrCreate(['student_id' => $student->id, 'status' => 'open']);
    }

    public static function week(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Kolkata')->startOfWeek();
    }

    /** @return Collection<int, Student> the mentor's current students (college mentors: only students still active in the college's batches) */
    public function students(User $mentor): Collection
    {
        $ids = MentorAssignment::query()->where('mentor_id', $mentor->id)->whereNull('ended_at')->pluck('student_id');
        if ($mentor->partner_id) {
            $ids = $ids->intersect(self::collegeStudentIds($mentor->partner_id));
        }

        return Student::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    public function mentors(User $mentor, Student $student): bool
    {
        return $this->students($mentor)->contains('id', $student->id);
    }

    /** @return list<int> students active in any batch of the college */
    public static function collegeStudentIds(int $partnerId): array
    {
        return BatchStudent::query()->join('batches', 'batches.id', '=', 'batch_students.batch_id')
            ->where('batches.partner_id', $partnerId)->where('batches.active', true)->where('batch_students.status', 'active')
            ->distinct()->pluck('batch_students.student_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function current(Student $student): ?MentorAssignment
    {
        return MentorAssignment::query()->with('mentor', 'partner')->where('student_id', $student->id)->whereNull('ended_at')->latest('id')->first();
    }

    /** Gives a student to a mentor (or takes them away when $mentor is null); the earlier mentor's records stay for handover. */
    public function assign(Student $student, ?User $mentor, User $by, ?int $partnerId): void
    {
        $now = self::current($student);
        if ($now && $mentor && $now->mentor_id === $mentor->id) {
            return;
        }
        if ($mentor && $this->students($mentor)->count() >= self::caseload()) {
            throw ValidationException::withMessages(['mentor_id' => "{$mentor->name} already has a full caseload (".self::caseload().').']);
        }
        $now?->update(['ended_at' => now()]);
        if ($mentor) {
            MentorAssignment::query()->create(['mentor_id' => $mentor->id, 'student_id' => $student->id, 'partner_id' => $partnerId, 'assigned_by' => $by->id]);
        }
        AuditLog::record('mentor.assigned', $student, ['mentor_id' => $mentor?->id], 'user', $by->id);
    }

    /** Shares the college's students without a mentor among its mentors, fewest first, up to the caseload. */
    public function shareOut(Partner $partner, User $by): int
    {
        $mentors = User::query()->where('partner_id', $partner->id)->get()->filter->isMentor()->values();
        if ($mentors->isEmpty()) {
            return 0;
        }
        $ids = self::collegeStudentIds($partner->id);
        $taken = MentorAssignment::query()->whereIn('student_id', $ids)->whereNull('ended_at')->whereIn('mentor_id', $mentors->pluck('id'))->pluck('student_id')->all();
        $load = $mentors->mapWithKeys(fn (User $m) => [$m->id => $this->students($m)->count()])->all();
        $given = 0;
        foreach (Student::query()->whereIn('id', array_diff($ids, $taken))->orderBy('name')->get() as $s) {
            $id = collect($load)->filter(fn ($n) => $n < self::caseload())->sort()->keys()->first();
            if (! $id) {
                break;
            }
            $this->assign($s, $mentors->firstWhere('id', $id), $by, $partner->id);
            $load[$id]++;
            $given++;
        }

        return $given;
    }

    /** This week: only students who need attention, each with the reasons; and the rest. */
    public function thisWeek(User $mentor): array
    {
        $students = $this->students($mentor);
        $ids = $students->pluck('id')->all();
        $recent = $this->faculty->studyDays($ids, now()->subDays(Faculty::QUIET_DAYS));
        $thisWeek = $this->faculty->studyDays($ids, now()->subDays(7));
        $lastWeek = $this->faculty->studyDays($ids, now()->subDays(14))->map(fn ($n, $id) => $n - ($thisWeek[$id] ?? 0));
        $stuck = PracticeAttempt::query()->whereIn('student_id', $ids)->where('created_at', '>=', now()->subDays(7))->get(['student_id', 'unit_id', 'correct'])
            ->groupBy(fn ($a) => $a->student_id.'|'.$a->unit_id)->filter(fn ($g) => $g->count() >= 8 && $g->where('correct', true)->count() / $g->count() < 0.4)
            ->map(fn ($g) => [$g->first()->student_id, $g->first()->unit_id]);
        $titles = Unit::query()->whereIn('id', $stuck->pluck(1))->pluck('title', 'id');
        $batchIds = BatchStudent::query()->whereIn('student_id', $ids)->where('status', 'active')->get(['student_id', 'batch_id']);
        $missed = BatchTest::query()->whereIn('batch_id', $batchIds->pluck('batch_id')->unique())->where('closes_at', '<', now())->where('closes_at', '>=', now()->subDays(7))->get()
            ->flatMap(fn (BatchTest $t) => $batchIds->where('batch_id', $t->batch_id)->pluck('student_id')->diff(TestAttempt::query()->where('batch_test_id', $t->id)->pluck('student_id'))
                ->map(fn ($id) => [$id, $t->title]));
        $cheered = MentorMessage::query()->where('mentor_id', $mentor->id)->whereIn('student_id', $ids)->where('created_at', '>=', self::week()->utc())->pluck('student_id')->unique();

        $attention = [];
        $fine = [];
        foreach ($students as $s) {
            $why = [];
            $card = null;
            if (($recent[$s->id] ?? 0) === 0) {
                $why[] = 'No study in the last '.Faculty::QUIET_DAYS.' days';
                $card ??= 'comeback';
            } elseif (($lastWeek[$s->id] ?? 0) - ($thisWeek[$s->id] ?? 0) >= 3) {
                $why[] = 'A slower week than last';
                $card ??= 'comeback';
            }
            foreach ($stuck->where(0, $s->id) as [, $unitId]) {
                $why[] = 'Stuck on '.($titles[$unitId] ?? 'a chapter');
                $card ??= 'tough_chapter';
            }
            foreach ($missed->where(0, $s->id) as [, $title]) {
                $why[] = 'Missed '.$title;
            }
            $row = ['id' => $s->id, 'name' => $s->name ?: 'Student', 'days' => (int) ($thisWeek[$s->id] ?? 0), 'contacted' => $cheered->contains($s->id)];
            if ($why) {
                $attention[] = $row + ['why' => $why, 'card' => $card ?? 'steady'];
            } else {
                $fine[] = $row;
            }
        }

        return ['attention' => $attention, 'fine' => $fine, 'caseload' => self::caseload(), 'count' => count($ids)];
    }

    /** One student, as their mentor sees them: learning only. */
    public function student(User $mentor, Student $student): array
    {
        abort_unless($this->mentors($mentor, $student), 404);
        $sees = Batches::sees();
        $codes = collect($student->profile?->tracks() ?? ['neet'])->flatMap(fn ($t) => $t === 'jee' ? ['jee-main', 'jee-advanced'] : ['neet-ug'])->all();
        $units = Unit::query()->with('subject:id,name')->whereIn('subject_id', Subject::query()->whereIn('exam_id', Exam::query()->whereIn('code', $codes)->pluck('id'))->pluck('id'))
            ->orderBy('subject_id')->orderBy('position')->get();
        $states = $this->mastery->states($student, $units->pluck('id')->all());
        $week = self::week();

        return [
            'id' => $student->id,
            'name' => $student->name ?: 'Student',
            'chapters' => isset($sees['practice']) || isset($sees['weak']) ? $units->filter(fn (Unit $u) => ($states[$u->id]['state'] ?? 'not_started') !== 'not_started')
                ->map(fn (Unit $u) => ['title' => $u->title, 'subject' => $u->subject?->name, 'state' => $states[$u->id]['state'], 'level' => $states[$u->id]['level'] ?? null])->values()->all() : [],
            'tests' => isset($sees['tests']) ? TestAttempt::query()->where('student_id', $student->id)->where('status', 'submitted')->latest('submitted_at')->limit(8)->get()
                ->map(fn (TestAttempt $t) => ['title' => $t->title, 'score' => $t->score, 'max' => $t->max_score, 'on' => $t->submitted_at?->timezone('Asia/Kolkata')->format('d M'), 'batch' => (bool) $t->batch_test_id])->all() : [],
            'mistakes' => isset($sees['mistakes']) ? Mistake::query()->where('student_id', $student->id)->where('status', 'open')->get()->countBy(fn ($m) => $m->cause ?: 'not_sorted')->all() : [],
            'study_days_14' => isset($sees['study_days']) ? ($this->faculty->studyDays([$student->id], now()->subDays(14))[$student->id] ?? 0) : null,
            'messages' => MentorMessage::query()->with('mentor:id,name')->where('student_id', $student->id)->latest('id')->limit(15)->get()
                ->map(fn (MentorMessage $m) => $this->messageRow($m, $student) + ['from' => $m->mentor?->name])->all(),
            'checkins' => MentorCheckin::query()->with('mentor:id,name')->where('student_id', $student->id)->latest('week_of')->latest('id')->limit(12)->get()
                ->map(fn (MentorCheckin $c) => ['week' => $c->week_of->format('d M'), 'text' => $c->text, 'by' => $c->mentor?->name, 'mine' => $c->mentor_id === $mentor->id])->all(),
            'this_week_checkin' => MentorCheckin::query()->where('student_id', $student->id)->where('mentor_id', $mentor->id)->whereDate('week_of', $week->toDateString())->value('text'),
            'referred' => CounsellorReferral::query()->where('student_id', $student->id)->where('status', '!=', 'closed')->exists(),
        ];
    }

    public function cheer(User $mentor, Student $student, string $card): MentorMessage
    {
        abort_unless($this->mentors($mentor, $student) && isset(self::CARDS[$card]), 404);

        return $this->send($mentor, $student, ['kind' => 'cheer', 'card' => $card, 'text' => self::CARDS[$card]]);
    }

    public function note(User $mentor, Student $student, string $text): MentorMessage
    {
        abort_unless($this->mentors($mentor, $student), 404);
        if ($why = Screen::check($text)) {
            throw ValidationException::withMessages(['text' => $why]);
        }

        return $this->send($mentor, $student, ['kind' => 'note', 'text' => trim($text)]);
    }

    public function goal(User $mentor, Student $student, string $metric, int $target): MentorMessage
    {
        abort_unless($this->mentors($mentor, $student) && isset(self::METRICS[$metric]), 404);
        MentorMessage::query()->where('student_id', $student->id)->where('kind', 'goal')->whereDate('week_of', self::week()->toDateString())
            ->where('goal_status', 'proposed')->update(['goal_status' => 'replaced']);

        return $this->send($mentor, $student, ['kind' => 'goal', 'metric' => $metric, 'target' => $target, 'goal_status' => 'proposed',
            'week_of' => self::week()->toDateString(), 'text' => "Goal for this week: {$target} ".self::METRICS[$metric].'.']);
    }

    private function send(User $mentor, Student $student, array $d): MentorMessage
    {
        $m = MentorMessage::query()->create($d + ['mentor_id' => $mentor->id, 'student_id' => $student->id]);
        AuditLog::record('mentor.'.$d['kind'], $student, ['message_id' => $m->id], 'user', $mentor->id);

        return $m;
    }

    public function checkin(User $mentor, Student $student, string $text): MentorCheckin
    {
        abort_unless($this->mentors($mentor, $student), 404);

        return MentorCheckin::query()->updateOrCreate(['mentor_id' => $mentor->id, 'student_id' => $student->id, 'week_of' => self::week()->toDateString()], ['text' => trim($text)]);
    }

    /** "Talk to the counsellor": a reason category only, for HQ now and the counsellor portal in Sprint 11. */
    public static function refer(User $by, Student $student, string $reason, string $role): CounsellorReferral
    {
        abort_unless(isset(CounsellorReferral::REASONS[$reason]), 422);
        $open = CounsellorReferral::query()->where('student_id', $student->id)->where('status', 'open')->first();
        $r = $open ?? CounsellorReferral::query()->create(['student_id' => $student->id, 'referred_by' => $by->id, 'referrer_role' => $role, 'reason' => $reason]);
        AuditLog::record('counsellor.referral', $student, ['referral_id' => $r->id, 'role' => $role], 'user', $by->id);

        return $r;
    }

    /** How far the student is with a goal this week. */
    public static function progress(Student $student, string $metric, CarbonImmutable $week): int
    {
        $from = $week->utc();

        return match ($metric) {
            'practice_sessions' => PracticeSession::query()->where('student_id', $student->id)->where('status', 'completed')->where('completed_at', '>=', $from)->count(),
            'tests' => TestAttempt::query()->where('student_id', $student->id)->where('status', 'submitted')->where('submitted_at', '>=', $from)->count(),
            default => (int) (app(Faculty::class)->studyDays([$student->id], $from)[$student->id] ?? 0),
        };
    }

    public function messageRow(MentorMessage $m, Student $student): array
    {
        $row = ['id' => $m->id, 'kind' => $m->kind, 'text' => $m->text, 'at' => $m->created_at->timezone('Asia/Kolkata')->format('d M')];
        if ($m->kind === 'goal') {
            $row['goal'] = ['metric' => $m->metric, 'label' => self::METRICS[$m->metric] ?? $m->metric, 'target' => $m->student_target ?? $m->target,
                'mentor_target' => $m->target, 'status' => $m->goal_status,
                'done' => $m->week_of && $m->week_of->isSameDay(self::week()) ? self::progress($student, $m->metric, self::week()) : null];
        }

        return $row;
    }

    /** What the student sees: their mentor and what the mentor sent (marks them seen). */
    public function forStudent(Student $student): array
    {
        $a = self::current($student);
        if ($a && $a->partner_id && ! in_array($student->id, self::collegeStudentIds($a->partner_id), true)) {
            $a = null;
        }
        $msgs = MentorMessage::query()->where('student_id', $student->id)->where(fn ($q) => $q->whereNull('goal_status')->orWhere('goal_status', '!=', 'replaced'))
            ->latest('id')->limit(20)->get();
        MentorMessage::query()->whereIn('id', $msgs->whereNull('seen_at')->pluck('id'))->update(['seen_at' => now()]);

        return [
            'mentor' => $a ? ['name' => $a->mentor->name, 'from' => $a->partner?->name ?? 'Mayura Virtual Academy'] : null,
            'can_request' => ! $a && self::mvaOn(),
            'requested' => ! $a && MentorRequest::query()->where('student_id', $student->id)->where('status', 'open')->exists(),
            'sees' => array_values(Batches::sees()), 'never' => Batches::NEVER,
            'messages' => $msgs->map(fn (MentorMessage $m) => $this->messageRow($m, $student))->values()->all(),
        ];
    }

    /** The student accepts a goal or changes the number. */
    public function answerGoal(Student $student, MentorMessage $m, string $answer, ?int $target): void
    {
        abort_unless($m->student_id === $student->id && $m->kind === 'goal' && in_array($m->goal_status, ['proposed', 'accepted', 'changed'], true), 404);
        $m->update($answer === 'accept'
            ? ['goal_status' => 'accepted', 'student_target' => null, 'answered_at' => now()]
            : ['goal_status' => 'changed', 'student_target' => max(1, min(14, (int) $target)), 'answered_at' => now()]);
    }
}
