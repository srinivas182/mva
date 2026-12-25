<?php

namespace App\Services\Learning;

use App\Enums\ContentType;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Diagnostic;
use App\Models\Exam;
use App\Models\PlanTask;
use App\Models\PracticeSession;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Services\Content\Publishing;
use App\Services\Exams\ExamChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The daily planner (Sprint 4A).
 *
 * - Built from the starting map(s), the daily study time and the exam path(s). Chapters that are
 *   "building" come first, then new, then not checked; strong chapters get practice only.
 * - Subjects are interleaved so a day is never one subject only.
 * - NEET + JEE: a Physics or Chemistry chapter that appears in both syllabuses is planned once
 *   and counts for both.
 * - Each practice starts at a level from the map (new L1, building L2, strong L3); it rises with
 *   right answers in the practice itself (Sprint 5).
 * - A revision comes back a few days after the practice (spaced revision).
 * - Missed days: unfinished tasks are re-spread over the next few days (HQ rule, default 3), with
 *   a daily cap so nothing piles up, and a kind note from Gargi. Never a red mark.
 */
class Planner
{
    public const DEFAULTS = [
        'spread_days' => 3,       // missed work is spread over this many days, starting today
        'max_overload_pct' => 125, // a day may hold up to this share of the student's daily time
        'horizon_days' => 14,     // how far ahead the plan is kept filled
        'lesson_minutes' => 12,
        'practice_minutes' => 20,
        'revise_minutes' => 10,
        'revise_after_days' => 3,
    ];

    private const ORDER = ['building' => 0, 'new' => 1, 'not_checked' => 2, 'strong' => 3];

    private const LEVEL = ['building' => 2, 'new' => 1, 'not_checked' => 1, 'strong' => 3];

    public function rules(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) AppSetting::get('planner.rules', []), self::DEFAULTS));
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Kolkata')->startOfDay();
    }

    /** Today's plan, after moving missed work forward and topping up the horizon. */
    public function day(Student $student, ?CarbonImmutable $today = null): array
    {
        $today ??= self::today();
        $moved = $this->replan($student, $today);
        $final = app(ExamChecklist::class)->inFinalWeek($student, $today);
        if ($final) {
            $this->finalWeek($student, $today, $final);
        } else {
            $this->extend($student, $today);
            $this->weeklyTest($student, $today);
            if ($student->profile?->isRepeater()) {
                $this->repeaterTasks($student, $today);
            }
        }

        $tasks = PlanTask::query()->where('student_id', $student->id)->whereDate('day', $today->toDateString())->orderBy('position')->get();
        $week = PlanTask::query()->where('student_id', $student->id)
            ->whereBetween('day', [$today->subDays(6)->toDateString(), $today->toDateString()])
            ->get()->groupBy(fn (PlanTask $t) => $t->day->toDateString());

        $first = $tasks->firstWhere('status', 'planned');
        $note = match (true) {
            (bool) $final => __('final_week.note', ['days' => $final['days_left'], 'exam' => $final['exam']->name]),
            $moved === 1 => __('planner.moved_one'),
            $moved > 1 => __('planner.moved_many', ['count' => $moved]),
            $tasks->isNotEmpty() && ! $first => __('planner.all_done'),
            default => null,
        };

        $lessons = $this->lessonsFor($tasks->where('kind', 'lesson')->pluck('unit_id')->unique()->all());

        return [
            'date' => $today->toDateString(),
            'tasks' => $tasks->map(fn (PlanTask $t) => $t->toApi() + ['lesson_id' => $t->kind === 'lesson' ? ($lessons[$t->unit_id] ?? null) : null])->values()->all(),
            'minutes' => ['planned' => (int) $tasks->sum('minutes'), 'done' => (int) $tasks->where('status', 'done')->sum('minutes')],
            'note' => $note,
            'focus' => $first ? __('planner.focus', ['title' => $first->title]) : ($tasks->isEmpty() ? __('planner.rest_day') : null),
            'week' => collect(range(6, 0))->map(function (int $back) use ($today, $week) {
                $d = $today->subDays($back)->toDateString();
                $rows = $week->get($d, collect());

                return ['date' => $d, 'planned' => (int) $rows->sum('minutes'), 'done' => (int) $rows->where('status', 'done')->sum('minutes')];
            })->all(),
        ];
    }

    /** The next few days, for the week view. */
    public function upcoming(Student $student, int $days = 7, ?CarbonImmutable $today = null): array
    {
        $today ??= self::today();
        $tasks = PlanTask::query()->where('student_id', $student->id)
            ->whereBetween('day', [$today->toDateString(), $today->addDays($days - 1)->toDateString()])
            ->orderBy('day')->orderBy('position')->get()->groupBy(fn (PlanTask $t) => $t->day->toDateString());

        $lessons = $this->lessonsFor($tasks->flatten()->where('kind', 'lesson')->pluck('unit_id')->unique()->values()->all());

        return collect(range(0, $days - 1))->map(fn (int $i) => [
            'date' => $d = $today->addDays($i)->toDateString(),
            'tasks' => $tasks->get($d, collect())->map(fn (PlanTask $t) => $t->toApi() + ['lesson_id' => $t->kind === 'lesson' ? ($lessons[$t->unit_id] ?? null) : null])->values()->all(),
        ])->all();
    }

    public function complete(PlanTask $task): PlanTask
    {
        if ($task->status !== 'done') {
            $task->update(['status' => 'done', 'done_at' => now()]);
        }

        return $task;
    }

    /**
     * Moves unfinished tasks from past days into the next few days. Returns how many moved.
     * Each goes to the lightest day in the window that stays under the cap; if none has room it
     * goes to the first day after the window with room.
     */
    public function replan(Student $student, CarbonImmutable $today): int
    {
        $missed = PlanTask::query()->where('student_id', $student->id)->where('status', 'planned')
            ->whereDate('day', '<', $today->toDateString())->orderBy('day')->orderBy('position')->get();
        if ($missed->isEmpty()) {
            return 0;
        }
        $this->place($student, $missed, $today);

        return $missed->count();
    }

    /** Puts tasks on the lightest days from $from on, within the overload cap (shared by replanning and lighter days). */
    private function place(Student $student, $missed, CarbonImmutable $today): void
    {
        $rules = $this->rules();
        $cap = $this->capacity($student) * $rules['max_overload_pct'] / 100;
        $load = fn (string $d) => (int) PlanTask::query()->where('student_id', $student->id)->whereDate('day', $d)->sum('minutes');

        DB::transaction(function () use ($missed, $today, $rules, $cap, $load) {
            foreach ($missed as $task) {
                $window = collect(range(0, max(1, (int) $rules['spread_days']) - 1))->map(fn ($i) => $today->addDays($i)->toDateString());
                $target = $window->map(fn ($d) => ['d' => $d, 'load' => $load($d)])
                    ->filter(fn ($x) => $cap >= $x['load'] + $task->minutes)->sortBy('load')->first()['d'] ?? null;
                for ($i = $window->count(); $target === null; $i++) {
                    $d = $today->addDays($i)->toDateString();
                    if ($load($d) + $task->minutes <= $cap || $i > 60) {
                        $target = $d;
                    }
                }
                $position = (int) PlanTask::query()->where('student_id', $task->student_id)->whereDate('day', $target)->max('position') + 1;
                $task->update(['day' => $target, 'position' => $position, 'moved_from' => $task->moved_from ?? $task->day]);
            }
        });
    }

    /**
     * Sprint 12A, a lighter day: keep today's first planned task (up to about $minutes) and move the
     * rest to the next days, so the student still does something and the streak of effort holds.
     */
    public function lighten(Student $student, CarbonImmutable $today, int $minutes = 15): int
    {
        $planned = PlanTask::query()->where('student_id', $student->id)->where('status', 'planned')->whereDate('day', $today->toDateString())->orderBy('position')->get();
        $keep = $planned->first();
        $move = $planned->slice(1)->values();
        if ($keep && $keep->minutes > $minutes) {
            $keep->update(['minutes' => $minutes]);
        }
        if ($move->isNotEmpty()) {
            $this->place($student, $move, $today->addDay());
        }

        return $move->count();
    }

    /**
     * The weekly test (Sprint 6): once the student has studied in the last two weeks, the next
     * weekly test day (Sunday by default, HQ can change it) gets a "Weekly test" task.
     */
    public function weeklyTest(Student $student, CarbonImmutable $today): void
    {
        $plan = app(Tests::class)->plan();
        $weekday = (int) ($plan['weekly']['day'] ?? 0);
        $day = $today->addDays(($weekday - $today->dayOfWeek + 7) % 7);
        $active = PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->where('done_at', '>=', $today->subDays(14))->exists()
            || PracticeSession::query()->where('student_id', $student->id)->where('created_at', '>=', $today->subDays(14))->exists();
        if (! $active || PlanTask::query()->where('student_id', $student->id)->where('kind', 'test')->whereDate('day', $day->toDateString())->exists()) {
            return;
        }
        $position = (int) PlanTask::query()->where('student_id', $student->id)->whereDate('day', $day->toDateString())->max('position') + 1;
        PlanTask::create([
            'student_id' => $student->id, 'day' => $day->toDateString(), 'position' => $position, 'kind' => 'test', 'unit_id' => null,
            'subject' => 'All subjects', 'title' => __('planner.weekly_test'), 'tracks' => $student->profile?->tracks() ?? [],
            'minutes' => (int) ($plan['weekly']['minutes'] ?? 45), 'status' => 'planned',
        ]);
    }

    /**
     * Sprint 19E: the repeater track adds more papers: a mini mock every Wednesday, and every three weeks
     * a part test (the revision pack's test) for the part of the syllabus practised most in that time.
     */
    public function repeaterTasks(Student $student, CarbonImmutable $today): void
    {
        $active = PracticeSession::query()->where('student_id', $student->id)->where('created_at', '>=', $today->subDays(14))->exists();
        if (! $active) {
            return;
        }
        $wed = $today->addDays((3 - $today->dayOfWeek + 7) % 7);
        $tracks = $student->profile?->tracks() ?? [];
        $put = function (CarbonImmutable $day, array $row) use ($student) {
            $position = (int) PlanTask::query()->where('student_id', $student->id)->whereDate('day', $day->toDateString())->max('position') + 1;
            PlanTask::create($row + ['student_id' => $student->id, 'day' => $day->toDateString(), 'position' => $position, 'status' => 'planned']);
        };
        if (! PlanTask::query()->where('student_id', $student->id)->where('kind', 'mock')->whereDate('day', $wed->toDateString())->exists()) {
            $put($wed, ['kind' => 'mock', 'unit_id' => null, 'subject' => 'All subjects', 'title' => __('planner.mini_mock'), 'tracks' => $tracks,
                'minutes' => (int) round(180 * (float) (app(Tests::class)->plan()['mini_mock']['scale'] ?? 0.25))]);
        }
        $recentPart = PlanTask::query()->where('student_id', $student->id)->where('kind', 'part_test')->whereDate('day', '>', $today->subDays(21)->toDateString())->exists();
        $firstPractice = PracticeSession::query()->where('student_id', $student->id)->min('created_at');
        if ($recentPart || ! $firstPractice || CarbonImmutable::parse($firstPractice)->gt($today->subDays(21))) {
            return;
        }
        $unitId = PracticeSession::query()->where('student_id', $student->id)->where('created_at', '>=', $today->subDays(21))->whereNotNull('unit_id')
            ->selectRaw('unit_id, count(*) as n')->groupBy('unit_id')->orderByDesc('n')->value('unit_id');
        if ($unitId && ($unit = Unit::find($unitId))) {
            $put($today->addDay(), ['kind' => 'part_test', 'unit_id' => $unit->id, 'subject' => (string) $unit->subject?->name,
                'title' => __('planner.part_test', ['part' => app(Revision::class)->title($unit)]), 'tracks' => $tracks,
                'minutes' => (int) (app(Tests::class)->plan()['part']['minutes'] ?? 40)]);
        }
    }

    /**
     * Sprint 14D: the last seven days before the real exam. No new chapters: planned lessons and
     * practice of chapters never started are taken off. Each day gets short recaps of chapters the
     * student has learnt (the ones still building first), two practice papers at the real exam time,
     * a light day before with the checklist, and nothing on the exam day itself.
     *
     * @param  array{exam: Exam, starts: CarbonImmutable, days_left: int}  $final
     */
    public function finalWeek(Student $student, CarbonImmutable $today, array $final): void
    {
        $examDay = $final['starts']->startOfDay();
        $queue = $this->queue($student)->keyBy('unit_id');
        $untouched = $queue->filter(fn ($u) => in_array($u['state'], ['new', 'not_checked'], true))->keys();
        $learnt = PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->whereIn('kind', ['practice', 'lesson'])->pluck('unit_id')->unique();

        PlanTask::query()->where('student_id', $student->id)->where('status', 'planned')->where('day', '>=', $today->toDateString())
            ->where(fn ($q) => $q->where('kind', 'lesson')
                ->orWhere(fn ($q) => $q->whereIn('kind', ['practice', 'revise'])->whereIn('unit_id', $untouched)->whereNotIn('unit_id', $learnt))
                ->orWhere('day', '>=', $examDay->toDateString()))
            ->delete();

        $cap = $this->capacity($student);
        $minutes = 15;
        $chapters = $queue->filter(fn ($u) => $learnt->contains($u['unit_id']) || in_array($u['state'], ['building', 'strong'], true))
            ->sortBy(fn ($u) => self::ORDER[$u['state']])->values();
        $recapped = PlanTask::query()->where('student_id', $student->id)->where('kind', 'recap')->pluck('unit_id')->flip();
        $chapters = $chapters->reject(fn ($u) => $recapped->has($u['unit_id']))->values();
        $tracks = $student->profile?->tracks() ?? [];

        $paperMinutes = (int) (app(Tests::class)->plan()['weekly']['minutes'] ?? 45);

        DB::transaction(function () use ($student, $today, $examDay, $cap, $minutes, $chapters, $tracks, $final, $paperMinutes) {
            $next = 0;
            for ($d = $today; $d->lt($examDay); $d = $d->addDay()) {
                $key = $d->toDateString();
                $left = (int) $d->diffInDays($examDay);
                $rows = PlanTask::query()->where('student_id', $student->id)->whereDate('day', $key)->get();
                $position = (int) $rows->max('position');
                $add = function (array $row) use ($student, $key, &$position) {
                    PlanTask::create($row + ['student_id' => $student->id, 'day' => $key, 'position' => ++$position, 'status' => 'planned']);
                };
                if (in_array($left, [5, 3], true) && ! $rows->where('kind', 'test')->count()) {
                    $add(['kind' => 'test', 'unit_id' => null, 'subject' => 'All subjects', 'title' => __('final_week.paper'),
                        'tracks' => $tracks, 'minutes' => $paperMinutes, 'reason' => __('final_week.paper_reason', ['time' => $final['starts']->format('g:i a')])]);
                }
                if ($left === 1 && ! $rows->where('kind', 'checklist')->count()) {
                    $add(['kind' => 'checklist', 'unit_id' => null, 'subject' => 'Exam day', 'title' => __('final_week.checklist_task'),
                        'tracks' => $tracks, 'minutes' => 10, 'reason' => __('final_week.reason')]);
                }
                $room = $left === 1 ? 2 : intdiv(max(0, $cap - (int) $rows->where('status', 'planned')->sum('minutes')), $minutes);
                for ($i = 0; $i < $room && $next < $chapters->count(); $i++, $next++) {
                    $u = $chapters[$next];
                    $add(['kind' => 'recap', 'minutes' => $minutes, 'level' => null, 'reason' => __('final_week.reason')] + $this->base($u));
                }
            }
        });
    }

    /**
     * Chapters a test showed need work (Sprint 6): their practice comes back within the next few
     * days (the lightest days first), with the reason shown on the task. Returns what was planned.
     *
     * @param  array<int, int>  $unitIds
     * @return array<int, array{unit_id: int, title: string, day: string}>
     */
    public function focus(Student $student, array $unitIds, string $reason, ?CarbonImmutable $today = null): array
    {
        $today ??= self::today();
        $rules = $this->rules();
        $cap = $this->capacity($student) * $rules['max_overload_pct'] / 100;
        $queue = $this->queue($student)->keyBy('unit_id');
        $planned = [];
        foreach ($unitIds as $unitId) {
            $unit = $queue->get($unitId);
            if (! $unit) {
                continue;
            }
            $days = collect(range(1, 3))->map(fn ($i) => $today->addDays($i)->toDateString());
            $target = $days->map(fn ($d) => ['d' => $d, 'load' => (int) PlanTask::query()->where('student_id', $student->id)->whereDate('day', $d)->sum('minutes')])
                ->sortBy(fn ($x) => [$cap < $x['load'] + (int) $rules['practice_minutes'] ? 1 : 0, $x['load']])->first()['d'];
            $task = PlanTask::query()->firstOrNew(['student_id' => $student->id, 'unit_id' => $unitId, 'kind' => 'practice']);
            if ($task->exists && $task->status === 'planned' && $task->day->toDateString() <= $target) {
                $task->update(['reason' => $reason]);
                $planned[] = ['unit_id' => $unitId, 'title' => $unit['title'], 'day' => $task->day->toDateString()];

                continue;
            }
            $position = (int) PlanTask::query()->where('student_id', $student->id)->whereDate('day', $target)->max('position') + 1;
            $task->fill($this->base($unit) + [
                'day' => $target, 'position' => $position, 'minutes' => (int) $rules['practice_minutes'],
                'level' => $task->level ?? self::LEVEL[$unit['state']], 'status' => 'planned', 'done_at' => null, 'moved_from' => null, 'reason' => $reason,
            ])->save();
            $planned[] = ['unit_id' => $unitId, 'title' => $unit['title'], 'day' => $target];
        }

        return $planned;
    }

    /** Keeps the plan filled up to the horizon with chapters not yet planned. */
    public function extend(Student $student, CarbonImmutable $today): void
    {
        $rules = $this->rules();
        $end = $today->addDays((int) $rules['horizon_days'] - 1);
        $planned = PlanTask::query()->where('student_id', $student->id)->get(['unit_id', 'kind', 'day', 'minutes']);
        $have = $planned->map(fn ($t) => $t->unit_id.':'.$t->kind)->flip();
        $queue = $this->queue($student)->reject(fn ($u) => $have->has($u['unit_id'].':practice'))->values();
        if ($queue->isEmpty()) {
            return;
        }
        $cap = $this->capacity($student);
        $repeater = (bool) $student->profile?->isRepeater();
        $load = $planned->groupBy(fn ($t) => $t->day->toDateString())->map->sum('minutes');
        $day = $today;
        $revisions = []; // date => [items]
        $rows = [];
        $add = function (CarbonImmutable $d, array $item) use (&$rows, &$load) {
            $key = $d->toDateString();
            $rows[] = $item + ['day' => $key];
            $load[$key] = ($load[$key] ?? 0) + $item['minutes'];
        };

        foreach ($queue as $unit) {
            $tasks = [];
            // Sprint 19E: repeaters have met every chapter once, so lessons are planned only where the check found gaps.
            $needsLesson = $repeater ? in_array($unit['state'], ['building', 'new'], true) : $unit['state'] !== 'strong';
            if ($needsLesson && ! $have->has($unit['unit_id'].':lesson')) {
                $tasks[] = ['kind' => 'lesson', 'minutes' => (int) $rules['lesson_minutes'], 'level' => null];
            }
            $tasks[] = ['kind' => 'practice', 'minutes' => (int) $rules['practice_minutes'], 'level' => self::LEVEL[$unit['state']]];
            foreach ($tasks as $t) {
                while (true) {
                    $key = $day->toDateString();
                    foreach ($revisions[$key] ?? [] as $rev) {
                        $add($day, $rev);
                    }
                    unset($revisions[$key]);
                    if (($load[$key] ?? 0) + $t['minutes'] <= $cap || ($load[$key] ?? 0) === 0) {
                        break;
                    }
                    $day = $day->addDay();
                }
                if ($day->gt($end)) {
                    break 2;
                }
                $add($day, $t + $this->base($unit));
                if ($t['kind'] === 'practice') {
                    $revisions[$day->addDays((int) $rules['revise_after_days'])->toDateString()][] =
                        ['kind' => 'revise', 'minutes' => (int) $rules['revise_minutes'], 'level' => null] + $this->base($unit);
                }
            }
        }
        foreach ($revisions as $d => $items) {
            if ($d <= $end->toDateString()) {
                foreach ($items as $rev) {
                    $rows[] = $rev + ['day' => $d];
                }
            }
        }

        DB::transaction(function () use ($rows, $student) {
            foreach ($rows as $row) {
                $position = (int) PlanTask::query()->where('student_id', $student->id)->whereDate('day', $row['day'])->max('position') + 1;
                PlanTask::query()->firstOrCreate(
                    ['student_id' => $student->id, 'unit_id' => $row['unit_id'], 'kind' => $row['kind']],
                    $row + ['position' => $position, 'status' => 'planned'],
                );
            }
        });
    }

    /**
     * Every chapter of the student's exam path(s) for the Learn tab: grouped by subject in
     * syllabus order, with the map state (no scores), the first approved lesson and whether
     * the chapter's lesson is done.
     */
    public function chapters(Student $student): array
    {
        $queue = $this->queue($student);
        $lessons = $this->lessonsFor($queue->pluck('unit_id')->all());
        $done = PlanTask::query()->where('student_id', $student->id)->where('kind', 'lesson')->where('status', 'done')->pluck('unit_id')->flip();
        $order = Unit::query()->whereIn('id', $queue->pluck('unit_id'))->pluck('position', 'id');
        $mastery = app(Mastery::class)->states($student, $queue->pluck('unit_id')->all(), $queue->pluck('state', 'unit_id')->all());
        // Sprint 20E: the chapter's skill score out of 10 on each Learn row (null until the student has answered there).
        $skills = app(Tests::class)->exams($student)->flatMap(fn ($exam) => app(Skills::class)->forExam($student, $exam)['chapters'] ?? [])
            ->filter(fn ($c) => ($c['answers'] ?? 0) > 0)->mapWithKeys(fn ($c) => [$c['unit_id'] => $c['score10']]);

        return $queue->groupBy('subject')->map(fn (Collection $units, string $subject) => [
            'subject' => $subject,
            'chapters' => $units->sortBy(fn ($u) => $order[$u['unit_id']] ?? 0)->map(fn ($u) => [
                'unit_id' => $u['unit_id'], 'title' => $u['title'], 'state' => $u['state'], 'tracks' => $u['tracks'],
                'lesson_id' => $lessons[$u['unit_id']] ?? null, 'lesson_done' => $done->has($u['unit_id']),
                'mastery' => $mastery[$u['unit_id']]['state'] ?? 'not_started',
                'score10' => $skills[$u['unit_id']] ?? null,
            ])->values()->all(),
        ])->values()->all();
    }

    /** The first approved lesson of each chapter (null until experts approve one). */
    private function lessonsFor(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        return ContentItem::query()->join('topics', 'topics.id', '=', 'content_items.topic_id')
            ->where('content_items.type', ContentType::LessonScript)->tap(fn ($q) => Publishing::items($q))
            ->whereIn('topics.unit_id', $unitIds)->orderBy('topics.position')->orderBy('content_items.id')
            ->get(['content_items.id', 'topics.unit_id'])->groupBy('unit_id')->map(fn ($g) => $g->first()->id)->all();
    }

    /** Minutes a day the student chose in onboarding. */
    private function capacity(Student $student): int
    {
        return max(30, (int) ($student->profile?->daily_minutes ?? 60));
    }

    private function base(array $unit): array
    {
        return ['unit_id' => $unit['unit_id'], 'subject' => $unit['subject'], 'title' => $unit['title'], 'tracks' => $unit['tracks']];
    }

    /**
     * Every chapter of the student's exam path(s), in the order they should be learned:
     * by map state, then syllabus order, with subjects interleaved.
     *
     * @return Collection<int, array{unit_id:int, subject:string, title:string, tracks:array, state:string}>
     */
    public function queue(Student $student): Collection
    {
        $profile = $student->profile;
        if (! $profile) {
            return collect();
        }
        $chapters = []; // key: subject|title
        foreach ($profile->tracks() as $track) {
            $exam = Exam::query()->where('code', DiagnosticEngine::TRACK_EXAM[$track] ?? '')->first();
            if (! $exam) {
                continue;
            }
            $map = Diagnostic::query()->where('student_id', $student->id)->where('track', $track)->where('status', 'completed')->latest('id')->first()?->result;
            $states = collect();
            foreach ($map['subjects'] ?? [] as $part) {
                foreach ($part['units'] as $u) {
                    $states->put($u['unit_id'], $u['state']);
                }
            }
            $subjects = Subject::query()->where('exam_id', $exam->id)->orderBy('position')->get();
            foreach ($subjects as $subject) {
                foreach (Unit::query()->where('subject_id', $subject->id)->orderBy('position')->get() as $u) {
                    $key = mb_strtolower($subject->name).'|'.preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($u->title));
                    $state = $states->get($u->id, 'not_checked');
                    if (isset($chapters[$key])) { // shared NEET + JEE chapter: planned once, counts for both
                        $chapters[$key]['tracks'][] = $track;
                        if (self::ORDER[$state] < self::ORDER[$chapters[$key]['state']]) {
                            $chapters[$key]['state'] = $state;
                        }

                        continue;
                    }
                    $chapters[$key] = [
                        'unit_id' => $u->id, 'subject' => $subject->name, 'title' => $u->title, 'tracks' => [$track],
                        'state' => $state, 'order' => count($chapters),
                    ];
                }
            }
        }

        // Within each subject: by state, then syllabus order. Then take one from each subject in turn.
        $bySubject = collect($chapters)->groupBy('subject')->map(fn (Collection $c) => $c->sort(fn ($a, $b) => [self::ORDER[$a['state']], $a['order']] <=> [self::ORDER[$b['state']], $b['order']])->values());
        $out = collect();
        for ($i = 0; $bySubject->contains(fn ($c) => $c->has($i)); $i++) {
            foreach ($bySubject as $list) {
                if ($list->has($i)) {
                    $out->push(collect($list[$i])->except('order')->all());
                }
            }
        }

        return $out;
    }
}
