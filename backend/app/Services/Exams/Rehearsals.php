<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\Rehearsal;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\TestAttempt;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 20B: five exam-day rehearsals.
 *
 * In the last eight weeks before the student's exam there are five full papers on the exam's
 * weekday and at its time, in the hall's format (OMR on paper for NEET, on screen for JEE), with
 * the whole day practised. Each ends with a short debrief that sets the focus for the next one.
 * The exam date, time and reporting time come from HQ's approved checklist; with no date there
 * are no rehearsals yet. Each student keeps their own first-10-minutes plan.
 */
class Rehearsals
{
    public function __construct(
        private readonly Tests $tests,
        private readonly PaperTests $papers,
        private readonly ExamChecklist $checklist,
    ) {}

    /** The rehearsals for the student's next exam, planned on first look and re-planned if the date moves. */
    public function forStudent(Student $student, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $next = $this->checklist->nextExam($student, $today);
        if (! $next) {
            return ['exam' => null, 'message' => __('rehearsals.no_date'), 'rehearsals' => [], 'plan' => $this->firstTen($student, null)];
        }
        /** @var Exam $exam */
        $exam = $next['exam'];
        $rows = $this->plan($student, $exam, $next['starts'], $today);
        $times = $this->times($student, $exam);

        return [
            'exam' => ['id' => $exam->id, 'code' => $exam->code, 'name' => $exam->name, 'date' => $next['starts']->toDateString(), 'days_left' => $next['days_left']],
            'mode' => config("rehearsals.mode.{$exam->code}", 'screen'),
            'times' => $times,
            'day_plan' => $this->dayPlan($exam, $times),
            'rehearsals' => $rows->map(fn (Rehearsal $r) => $this->present($r, $rows->count(), $today))->values()->all(),
            'plan' => $this->firstTen($student, $exam),
        ];
    }

    /** Five rows on the exam's weekday; slots already past when planning are left out. */
    public function plan(Student $student, Exam $exam, CarbonImmutable $starts, CarbonImmutable $today)
    {
        $date = $starts->startOfDay();
        // A moved exam date: unstarted rehearsals for the old date are planned again.
        Rehearsal::query()->where('student_id', $student->id)->where('exam_id', $exam->id)
            ->whereDate('exam_date', '!=', $date->toDateString())->whereNull('test_attempt_id')->delete();
        $existing = Rehearsal::query()->where('student_id', $student->id)->where('exam_id', $exam->id)->whereDate('exam_date', $date->toDateString())->orderBy('number')->get();
        if ($existing->isEmpty()) {
            $n = 0;
            foreach (config('rehearsals.days_before') as $days) {
                $on = $date->subDays($days);
                if ($on->lt($today)) {
                    continue;
                }
                Rehearsal::query()->create(['student_id' => $student->id, 'exam_id' => $exam->id, 'exam_date' => $date->toDateString(), 'number' => ++$n, 'planned_on' => $on->toDateString()]);
            }
            $existing = Rehearsal::query()->where('student_id', $student->id)->where('exam_id', $exam->id)->whereDate('exam_date', $date->toDateString())->orderBy('number')->get();
        }

        return $existing->load('attempt:id,status,score,max_score,paper');
    }

    /** Exam time and reporting time for this student (JEE Main: their shift). */
    public function times(Student $student, Exam $exam): array
    {
        $published = $this->checklist->record($exam->code)['published'] ?? [];
        $times = ['exam_time' => $published['exam_time'] ?? '09:00', 'reporting' => $published['reporting'] ?? null];
        $shifts = config("rehearsals.shifts.{$exam->code}");
        $shift = null;
        if ($shifts) {
            $shift = ($this->profile($student)?->first_ten['shift'] ?? null) ?: array_key_first($shifts);
            $times = $shifts[$shift];
        }

        return $times + ['shift' => $shift, 'shifts' => $shifts ? array_keys($shifts) : [], 'minutes' => (int) config("rehearsals.minutes.{$exam->code}", 180)];
    }

    /** The whole day, timed from the paper's start, the same for every rehearsal and the real day. */
    public function dayPlan(Exam $exam, array $times): array
    {
        $start = CarbonImmutable::parse('2000-01-01 '.$times['exam_time']);
        $reporting = $times['reporting'] ? CarbonImmutable::parse('2000-01-01 '.$times['reporting']) : $start->subMinutes(30);
        $afternoon = $start->hour >= 12;
        $wake = $afternoon ? CarbonImmutable::parse('2000-01-01 07:00') : $reporting->subMinutes(120);
        $fmt = fn (CarbonImmutable $t) => $t->format('g:i a');

        return [
            ['time' => $fmt($wake), 'text' => __('rehearsals.step_wake')],
            ['time' => $fmt($wake->addMinutes(15)), 'text' => __('rehearsals.step_breathe')],
            ['time' => $fmt($afternoon ? $start->subHours(3) : $reporting->subMinutes(90)), 'text' => __('rehearsals.step_meal')],
            ['time' => $fmt($reporting->subMinutes(90)), 'text' => __('rehearsals.step_leave')],
            ['time' => $fmt($reporting->subMinutes(30)), 'text' => __('rehearsals.step_reach', ['time' => $fmt($reporting)])],
            ['time' => $fmt($start), 'text' => __('rehearsals.step_start')],
            ['time' => $fmt($start->addMinutes($times['minutes'])), 'text' => __('rehearsals.step_end')],
        ];
    }

    public function present(Rehearsal $r, int $total, CarbonImmutable $today): array
    {
        $a = $r->attempt;
        $state = match (true) {
            $r->debriefed_at !== null => 'done',
            $a && $a->status === 'submitted' => 'debrief',
            $a !== null => 'in_progress',
            $r->planned_on->isSameDay($today) => 'today',
            $r->planned_on->lt($today) => 'missed',
            default => 'upcoming',
        };

        return [
            'id' => $r->id, 'number' => $r->number, 'title' => __('rehearsals.title', ['number' => $r->number, 'total' => $total]),
            'date' => $r->planned_on->toDateString(), 'state' => $state,
            'attempt' => $a ? ['id' => $a->id, 'status' => $a->status, 'mode' => ($a->paper['mode'] ?? 'screen') === 'omr' ? 'paper' : 'screen', 'score' => $a->score, 'max' => $a->max_score] : null,
            'debrief' => $r->debrief,
        ];
    }

    /** Starts the rehearsal's full paper, or returns the one already started. */
    public function start(Student $student, Rehearsal $r, ?string $mode = null): TestAttempt
    {
        abort_unless($r->student_id === $student->id, 404);
        if ($r->attempt) {
            return $r->attempt;
        }
        $mode ??= config("rehearsals.mode.{$r->exam->code}", 'screen');
        $attempt = $mode === 'paper'
            ? $this->papers->startForStudent($student, 'mock', $r->exam, null, true)
            : $this->tests->start($student, 'mock', $r->exam, null, null, true);
        $attempt->update(['title' => __('rehearsals.paper_title', ['number' => $r->number, 'exam' => $r->exam->name])]);
        $r->update(['test_attempt_id' => $attempt->id]);

        return $attempt;
    }

    /**
     * The debrief: marks, time per section, where marks leaked, the skip rule and the student's own
     * word on the first 10 minutes, compared with the last rehearsal, ending in one focus for next time.
     */
    public function debrief(Student $student, Rehearsal $r, string $followedPlan): array
    {
        abort_unless($r->student_id === $student->id, 404);
        $a = $r->attempt;
        if (! $a || $a->status !== 'submitted') {
            throw ValidationException::withMessages(['rehearsal' => 'Finish the paper first; the debrief comes straight after.']);
        }
        $an = $this->tests->analyse($a);
        $skip = (int) ($this->profile($student)?->first_ten['skip_minutes'] ?? config('rehearsals.skip_minutes'));
        $screen = ($a->paper['mode'] ?? 'screen') !== 'omr';
        $overSkip = $screen ? $a->responses()->where('seconds', '>', $skip * 60)->count() : null;
        $wrongMarks = (int) $an['marks_lost_to_wrong'];
        $blank = (int) $an['totals']['blank'];

        $focus = match (true) {
            $followedPlan === 'no' => __('rehearsals.focus_plan'),
            $overSkip !== null && $overSkip >= 3 => __('rehearsals.focus_skip', ['minutes' => $skip]),
            $wrongMarks >= 2 * max(1, $blank) => __('rehearsals.focus_wrong', ['marks' => $wrongMarks]),
            $blank > 0 => __('rehearsals.focus_blank', ['count' => $blank]),
            default => __('rehearsals.focus_plan'),
        };
        $previous = Rehearsal::query()->where('student_id', $student->id)->where('exam_id', $r->exam_id)->where('number', '<', $r->number)
            ->whereNotNull('debriefed_at')->orderByDesc('number')->first();
        $before = $previous?->debrief;
        $change = $before ? (int) $a->score - (int) $before['score'] : null;
        $leakChange = $before ? (int) $before['wrong_marks'] - $wrongMarks : null;
        $cheer = match (true) {
            $before === null => __('rehearsals.first', ['focus' => $focus]),
            $change > 0 => __('rehearsals.better', ['what' => __('rehearsals.what_score', ['change' => $change])]),
            $leakChange > 0 => __('rehearsals.better', ['what' => __('rehearsals.what_leak', ['count' => $leakChange])]),
            $change !== null && $change < -10 => __('rehearsals.tough', ['focus' => $focus]),
            default => __('rehearsals.same', ['focus' => $focus]),
        };
        $debrief = [
            'score' => (int) $a->score, 'max' => (int) $a->max_score, 'change' => $change,
            'sections' => collect($an['subjects'])->map(fn ($s) => ['subject' => $s['subject'], 'marks' => $s['marks'], 'max' => $s['max'],
                'minutes' => $screen ? (int) round($s['seconds'] / 60) : null])->values()->all(),
            'wrong_marks' => $wrongMarks, 'blank' => $blank, 'over_skip' => $overSkip, 'skip_minutes' => $skip,
            'followed_plan' => $followedPlan, 'fixes' => $an['readiness']['fixes'] ?? [], 'focus' => $focus, 'cheer' => $cheer,
        ];
        $r->update(['debrief' => $debrief, 'debriefed_at' => now()]);

        return $debrief;
    }

    /** The student's first-10-minutes plan, with sensible defaults from the paper's sections. */
    public function firstTen(Student $student, ?Exam $exam): array
    {
        $saved = $this->profile($student)?->first_ten ?? [];
        $exam ??= $this->tests->exams($student)->first();
        $sections = $exam ? collect($this->tests->blueprint($exam)['sections'] ?? [])->pluck('subject')->filter()->unique()->values()->all() : [];
        $order = collect($saved['order'] ?? [])->filter(fn ($s) => in_array($s, $sections, true))->values()->all();
        foreach ($sections as $s) {
            if (! in_array($s, $order, true)) {
                $order[] = $s;
            }
        }

        return [
            'order' => $order,
            'skip_minutes' => (int) ($saved['skip_minutes'] ?? config('rehearsals.skip_minutes')),
            'easy_scan' => (bool) ($saved['easy_scan'] ?? true),
            'shift' => $saved['shift'] ?? null,
        ];
    }

    public function saveFirstTen(Student $student, array $d): array
    {
        $profile = $this->profile($student);
        abort_unless($profile, 409);
        $profile->update(['first_ten' => array_filter([
            'order' => array_values($d['order'] ?? []), 'skip_minutes' => (int) ($d['skip_minutes'] ?? config('rehearsals.skip_minutes')),
            'easy_scan' => (bool) ($d['easy_scan'] ?? true), 'shift' => $d['shift'] ?? null,
        ], fn ($v) => $v !== null)]);

        return $this->firstTen($student->fresh(), null) + ['saved' => true];
    }

    /** Gargi's tips: the night before (kit and sleep) and the morning of (breathing and the plan). */
    public function tipLine(Student $student, CarbonImmutable $day, string $slot): ?string
    {
        $on = $slot === 'morning' ? $day : $day->addDay();
        $r = Rehearsal::query()->with('exam')->where('student_id', $student->id)->whereDate('planned_on', $on->toDateString())->whereNull('test_attempt_id')->first();
        if (! $r) {
            return null;
        }
        $time = CarbonImmutable::parse('2000-01-01 '.$this->times($student, $r->exam)['exam_time'])->format('g:i a');

        return __($slot === 'morning' ? 'rehearsals.tip_morning' : 'rehearsals.tip_eve', ['number' => $r->number, 'time' => $time]);
    }

    private function profile(Student $student): ?StudentProfile
    {
        return StudentProfile::query()->where('student_id', $student->id)->first();
    }
}
