<?php

namespace App\Services\Exams;

use App\Models\Batch;
use App\Models\Exam;
use App\Models\ExamDay;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Mayura Exam Day (Sprint 14C, decided 15 Dec 2026): a full mock once a month at the real exam's
 * time, for every student of that exam, on phone, computer or paper. Everyone who starts in the
 * start window finishes at the same time. No rank anywhere: each student gets a readiness report;
 * colleges see their batch's totals.
 */
class ExamDays
{
    /** The real exam's start time (India time) by exam code; others start at 10:00. */
    public const START = ['neet-ug' => '14:00', 'jee-main' => '09:00', 'jee-advanced' => '09:00'];

    public function __construct(private readonly Tests $tests, private readonly PaperTests $papers) {}

    /** Keeps the next few months scheduled: the first Sunday of each month, at the real exam time. */
    public function schedule(int $months = 3, ?CarbonImmutable $from = null): int
    {
        $from ??= CarbonImmutable::now('Asia/Kolkata');
        $made = 0;
        foreach (Exam::query()->where('is_active', true)->get() as $exam) {
            if (! $this->tests->blueprint($exam)) {
                continue;
            }
            for ($m = 0; $m < $months; $m++) {
                $month = $from->startOfMonth()->addMonths($m);
                $sunday = $month->dayOfWeek === 0 ? $month : $month->next(CarbonImmutable::SUNDAY);
                [$h, $i] = explode(':', self::START[$exam->code] ?? '10:00');
                $start = $sunday->setTime((int) $h, (int) $i)->utc();
                if ($start->lte(now()) || ExamDay::query()->where('exam_id', $exam->id)->whereBetween('starts_at', [$start->startOfDay(), $start->endOfDay()])->exists()) {
                    continue;
                }
                ExamDay::create([
                    'exam_id' => $exam->id, 'starts_at' => $start, 'minutes' => $this->tests->layout(null, 'mock', $exam)['minutes'],
                    'title' => __('exam_day.title', ['exam' => $exam->name, 'date' => $sunday->format('j M')]),
                ]);
                $made++;
            }
        }

        return $made;
    }

    /** The student's next Exam Day for each of their exams (or one going on now), with their own attempt. */
    public function forStudent(Student $student): array
    {
        $exams = $this->tests->exams($student)->pluck('id');
        $days = ExamDay::query()->with('exam:id,name,code')->whereIn('exam_id', $exams)->whereNull('cancelled_at')
            ->where('starts_at', '>=', now()->subHours(8))->orderBy('starts_at')->get()->unique('exam_id');
        $mine = TestAttempt::query()->where('student_id', $student->id)->whereIn('exam_day_id', $days->pluck('id'))->get()->keyBy('exam_day_id');

        return $days->map(fn (ExamDay $d) => $this->present($d, $mine[$d->id] ?? null))->values()->all();
    }

    public function present(ExamDay $d, ?TestAttempt $mine): array
    {
        return [
            'id' => $d->id, 'title' => $d->title, 'exam' => $d->exam->name, 'state' => $d->state(),
            'starts_at' => $d->starts_at->toIso8601String(), 'join_until' => $d->starts_at->copy()->addMinutes($d->join_minutes)->toIso8601String(),
            'ends_at' => $d->endsAt()->toIso8601String(), 'minutes' => $d->minutes,
            'attempt' => $mine ? ['id' => $mine->id, 'status' => $mine->status, 'mode' => $mine->paper['mode'] ?? 'screen'] : null,
        ];
    }

    /** Starts the student's paper: on screen (phone or computer) or on paper with an answer sheet. */
    public function start(Student $student, ExamDay $day, string $mode = 'screen'): TestAttempt
    {
        abort_unless($this->tests->exams($student)->contains('id', $day->exam_id), 404);
        $existing = TestAttempt::query()->where('student_id', $student->id)->where('exam_day_id', $day->id)->first();
        if ($existing) {
            return $existing;
        }
        if ($day->state() !== 'open') {
            throw ValidationException::withMessages(['exam_day' => match ($day->state()) {
                'upcoming', 'soon' => 'Mayura Exam Day starts at '.$day->starts_at->timezone('Asia/Kolkata')->format('g:i a').'. Read the instructions while you wait.',
                'running' => 'The start window has closed. The next Exam Day is next month; any mock is good practice meanwhile.',
                default => 'This Exam Day is over.',
            }]);
        }
        $attempt = $mode === 'paper'
            ? $this->papers->startForStudent($student, 'mock', $day->exam, null, true)
            : $this->tests->start($student, 'mock', $day->exam, null, null, true);
        // Everyone finishes together, as in the hall (on paper, the photo can be sent later the same week).
        $attempt->update([
            'exam_day_id' => $day->id, 'title' => $day->title,
            'deadline_at' => $mode === 'paper' ? $attempt->deadline_at : min($attempt->deadline_at, $day->endsAt()),
        ]);

        return $attempt;
    }

    /** A college's batch on an Exam Day: totals only, never names. */
    public function forBatch(Batch $batch): ?array
    {
        $students = $batch->activeStudentIds();
        $day = ExamDay::query()->whereNull('cancelled_at')->where('starts_at', '<=', now())->latest('starts_at')->first();
        if (! $day || $students === []) {
            return null;
        }
        $attempts = TestAttempt::query()->where('exam_day_id', $day->id)->whereIn('student_id', $students)->where('status', 'submitted')->get();
        $pct = $attempts->map(fn ($a) => $a->max_score ? round(100 * max(0, $a->score) / $a->max_score) : 0);
        $fixes = $attempts->flatMap(fn ($a) => collect($a->analysis['readiness']['fixes'] ?? [])->map(fn ($f) => strtok($f, '(.')))->countBy()->sortDesc()->take(3);

        return [
            'title' => $day->title, 'state' => $day->state(), 'taken' => $attempts->count(), 'students' => count($students),
            'spread' => ['0–39%' => $pct->filter(fn ($p) => $p < 40)->count(), '40–59%' => $pct->filter(fn ($p) => $p >= 40 && $p < 60)->count(),
                '60–79%' => $pct->filter(fn ($p) => $p >= 60 && $p < 80)->count(), '80–100%' => $pct->filter(fn ($p) => $p >= 80)->count()],
            'common_fixes' => $fixes->map(fn ($n, $f) => ['fix' => trim($f), 'students' => $n])->values()->all(),
        ];
    }

    /** Lines for Gargi's tips: the night before, the morning of, and the night after (taken or missed). */
    public function tipLine(Student $student, CarbonImmutable $day, string $slot): ?string
    {
        $exams = $this->tests->exams($student)->pluck('id');
        $on = fn (CarbonImmutable $d) => ExamDay::query()->whereIn('exam_id', $exams)->whereNull('cancelled_at')
            ->whereBetween('starts_at', [$d->startOfDay()->utc(), $d->endOfDay()->utc()])->first();
        $time = fn (ExamDay $e) => $e->starts_at->timezone('Asia/Kolkata')->format('g:i a');
        if ($slot === 'morning') {
            return ($e = $on($day)) ? __('exam_day.tip_morning', ['time' => $time($e)]) : null;
        }
        if ($e = $on($day)) {
            $taken = TestAttempt::query()->where('student_id', $student->id)->where('exam_day_id', $e->id)->exists();
            if ($taken) {
                return __('exam_day.tip_after');
            }
            $next = ExamDay::query()->where('exam_id', $e->exam_id)->whereNull('cancelled_at')->where('starts_at', '>', $e->starts_at)->orderBy('starts_at')->first();

            return $next ? __('exam_day.tip_missed', ['date' => $next->starts_at->timezone('Asia/Kolkata')->format('j M'), 'time' => $time($next)]) : null;
        }

        return ($e = $on($day->addDay())) ? __('exam_day.tip_eve', ['time' => $time($e)]) : null;
    }

    /** For HQ: upcoming and recent days with how many took part. */
    public function list(): Collection
    {
        return ExamDay::query()->with('exam:id,name')->withCount(['attempts', 'attempts as submitted_count' => fn ($q) => $q->where('status', 'submitted')])
            ->where('starts_at', '>=', now()->subMonths(3))->orderBy('starts_at')->get()
            ->map(fn (ExamDay $d) => ['id' => $d->id, 'title' => $d->title, 'exam' => $d->exam->name, 'state' => $d->state(),
                'starts_at' => $d->starts_at->timezone('Asia/Kolkata')->format('D j M Y, g:i a'), 'join_minutes' => $d->join_minutes, 'minutes' => $d->minutes,
                'started' => $d->attempts_count, 'submitted' => $d->submitted_count]);
    }
}
