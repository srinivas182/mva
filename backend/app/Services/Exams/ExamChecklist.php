<?php

namespace App\Services\Exams;

use App\Models\AppSetting;
use App\Models\Exam;
use App\Models\ExamChecklistTick;
use App\Models\Student;
use App\Models\User;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;

/**
 * Sprint 14D: the real exam date and the exam-day checklist, per exam.
 *
 * HQ keeps a draft (first filled from NTA's bulletin, config/exam_checklist.php) and approves it
 * each year; students only ever see the approved copy. Items carry an id made from their text,
 * so a changed instruction comes back unticked and is read again.
 */
class ExamChecklist
{
    public const FINAL_DAYS = 7;

    public function __construct(private readonly Tests $tests) {}

    public function groups(): array
    {
        return config('exam_checklist.groups');
    }

    /** HQ's record for an exam: the draft being edited and the copy students see. */
    public function record(string $code): array
    {
        $saved = (array) AppSetting::get("exam_checklist.$code", []);
        $draft = $saved['draft'] ?? $this->fromBulletin($code);

        return ['draft' => $draft, 'published' => $saved['published'] ?? null];
    }

    /** The first draft for a year: NTA's bulletin as summarised in config, no date yet. */
    public function fromBulletin(string $code): array
    {
        $b = config("exam_checklist.drafts.$code") ?? ['source' => '', 'exam_time' => '09:00', 'reporting' => '08:00', 'items' => []];

        return [
            'date' => null, 'exam_time' => $b['exam_time'], 'reporting' => $b['reporting'], 'source' => $b['source'],
            'items' => collect($this->groups())->mapWithKeys(fn ($g) => [$g => array_values($b['items'][$g] ?? [])])->all(),
        ];
    }

    public function saveDraft(string $code, array $draft): void
    {
        $r = $this->record($code);
        $draft['items'] = collect($this->groups())->mapWithKeys(fn ($g) => [$g => collect($draft['items'][$g] ?? [])
            ->map(fn ($t) => trim((string) $t))->filter()->values()->all()])->all();
        AppSetting::put("exam_checklist.$code", ['draft' => $draft, 'published' => $r['published']]);
    }

    /** HQ approves the draft for this year's exam: from now on students see it. */
    public function approve(string $code, User $by): array
    {
        $r = $this->record($code);
        $published = $r['draft'] + ['approved_at' => now()->toIso8601String(), 'approved_by' => $by->name];
        AppSetting::put("exam_checklist.$code", ['draft' => $r['draft'], 'published' => $published]);

        return $published;
    }

    public static function itemId(string $group, string $text): string
    {
        return $group.'-'.substr(md5($text), 0, 10);
    }

    /** When the exam starts, in IST, or null when HQ has not set an approved date. */
    public function examStart(string $code): ?CarbonImmutable
    {
        $p = $this->record($code)['published'];

        return ($p['date'] ?? null) ? CarbonImmutable::parse($p['date'].' '.($p['exam_time'] ?? '09:00'), 'Asia/Kolkata') : null;
    }

    /** The student's next real exam with an approved date (the nearest one if they take two). */
    public function nextExam(Student $student, ?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        return $this->tests->exams($student)
            ->map(fn (Exam $e) => ['exam' => $e, 'starts' => $this->examStart($e->code)])
            ->filter(fn ($x) => $x['starts'] && $x['starts']->startOfDay()->gte($today))
            ->sortBy(fn ($x) => $x['starts']->getTimestamp())
            ->map(fn ($x) => $x + ['days_left' => (int) $today->diffInDays($x['starts']->startOfDay())])
            ->first();
    }

    /** True from seven days before the exam up to the day before: revision only, no new chapters. */
    public function inFinalWeek(Student $student, CarbonImmutable $today): ?array
    {
        $next = $this->nextExam($student, $today);

        return $next && $next['days_left'] >= 1 && $next['days_left'] <= self::FINAL_DAYS ? $next : null;
    }

    /** What the app shows: countdown, the approved checklist with the student's ticks. */
    public function forStudent(Student $student): array
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $next = $this->nextExam($student, $today);
        $exam = $next['exam'] ?? $this->tests->exams($student)->first();
        if (! $exam) {
            return ['exam' => null];
        }
        $p = $this->record($exam->code)['published'];
        $ticked = ExamChecklistTick::query()->where('student_id', $student->id)->where('exam_code', $exam->code)->pluck('item')->flip();

        return [
            'exam' => ['code' => $exam->code, 'name' => $exam->name],
            'date' => $next ? $next['starts']->toIso8601String() : null,
            'days_left' => $next['days_left'] ?? null,
            'final_week' => $next && $next['days_left'] >= 1 && $next['days_left'] <= self::FINAL_DAYS,
            'reporting' => $p['reporting'] ?? null,
            'source' => $p['source'] ?? null,
            'approved_at' => $p['approved_at'] ?? null,
            'groups' => $p ? collect($this->groups())->map(fn ($g) => [
                'group' => $g,
                'items' => collect($p['items'][$g] ?? [])->map(fn ($t) => ['id' => $id = self::itemId($g, $t), 'text' => $t, 'ticked' => $ticked->has($id)])->values()->all(),
            ])->filter(fn ($g) => $g['items'])->values()->all() : [],
        ];
    }

    public function tick(Student $student, string $code, string $item, bool $on): void
    {
        abort_unless($this->tests->exams($student)->contains('code', $code), 404);
        $p = $this->record($code)['published'];
        $valid = collect($p['items'] ?? [])->flatMap(fn ($items, $g) => collect($items)->map(fn ($t) => self::itemId($g, $t)));
        abort_unless($valid->contains($item), 422, 'That item is not on the checklist.');
        $q = ['student_id' => $student->id, 'exam_code' => $code, 'item' => $item];
        $on ? ExamChecklistTick::query()->firstOrCreate($q) : ExamChecklistTick::query()->where($q)->delete();
    }

    /** Gargi's line for the final week (morning and night), the eve, and the exam morning. */
    public function tipLine(Student $student, CarbonImmutable $day, string $slot): ?string
    {
        $next = $this->nextExam($student, $day);
        if (! $next || $next['days_left'] > self::FINAL_DAYS) {
            return null;
        }
        $name = $next['exam']->name;
        $left = $next['days_left'];
        $p = $this->record($next['exam']->code)['published'];
        $reporting = ($p['reporting'] ?? null) ? CarbonImmutable::parse($p['reporting'])->format('g:i a') : null;

        return match (true) {
            $left === 0 && $slot === 'morning' => __('final_week.exam_morning', ['exam' => $name, 'time' => $reporting ?? '']),
            $left === 0 => __('final_week.exam_night', ['exam' => $name]),
            $left === 1 && $slot === 'night' => __('final_week.eve', ['exam' => $name]),
            $left === 1 => __('final_week.day_before', ['exam' => $name]),
            $slot === 'morning' => __('final_week.morning', ['days' => $left, 'exam' => $name]),
            default => __('final_week.night'),
        };
    }
}
