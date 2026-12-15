<?php

namespace App\Services\Pilots;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\Pilot;
use App\Models\PilotBatch;
use App\Models\PilotFeedback;
use App\Models\PilotStudent;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 15C: running a pilot so its result can be trusted. Success criteria are written down
 * and locked when the pilot starts (decided 15 Dec 2026; HQ can edit them until then). The
 * baseline and endline papers are fixed at the start: the same blueprint, different questions,
 * the same papers for every student and for the optional comparison group.
 */
class Pilots
{
    /** The criteria Srini accepted on 15 Dec 2026 for the first pilot. */
    public const DEFAULT_CRITERIA = [
        ['key' => 'four_plus_days', 'label' => 'Students studying on 4 or more days a week, in the last week', 'target' => 60, 'unit' => '%'],
        ['key' => 'median_hours', 'label' => 'Median study time a week, over the pilot', 'target' => 3.5, 'unit' => 'h'],
        ['key' => 'median_gain', 'label' => 'Median gain from baseline to endline check', 'target' => 10, 'unit' => 'points'],
        ['key' => 'chapters_strong', 'label' => 'Chapters in progress that reach strong', 'target' => 30, 'unit' => '%'],
        ['key' => 'feedback', 'label' => 'Average feedback score (students, parents, lecturers)', 'target' => 4.0, 'unit' => '/5'],
    ];

    /** Three short questions per person, each answered 1 (not at all) to 5 (very much). */
    public const QUESTIONS = [
        'student' => ['understand' => 'MVA helps me understand chapters I found hard', 'next' => 'I know what to study each day', 'recommend' => 'I would tell a friend to use MVA'],
        'parent' => ['regular' => 'My child studies more regularly than before', 'informed' => 'I know how my child is doing', 'recommend' => 'I would tell other parents about MVA'],
        'lecturer' => ['class' => 'MVA helps my students in class', 'time' => 'MVA saves me time (tests, marking, knowing who needs help)', 'recommend' => 'I would recommend MVA to other colleges'],
    ];

    public function __construct(private readonly Tests $tests) {}

    public function create(array $d, User $by): Pilot
    {
        $pilot = Pilot::query()->create(['name' => $d['name'], 'exam_id' => $d['exam_id'], 'status' => 'draft', 'demo' => (bool) ($d['demo'] ?? false),
            'weeks' => $d['weeks'] ?? 8, 'criteria' => self::DEFAULT_CRITERIA, 'created_by' => $by->id]);
        AuditLog::record('pilot.created', $pilot, ['name' => $pilot->name]);

        return $pilot;
    }

    private function draftOnly(Pilot $pilot): void
    {
        if ($pilot->status !== 'draft') {
            throw ValidationException::withMessages(['pilot' => 'This pilot has started: its criteria and groups are locked.']);
        }
    }

    /** @param array<int, array{key: string, target: float}> $criteria */
    public function update(Pilot $pilot, array $d): void
    {
        $this->draftOnly($pilot);
        $targets = collect($d['criteria'] ?? [])->keyBy('key');
        $criteria = collect($pilot->criteria)->map(fn ($c) => $targets->has($c['key']) ? ['target' => (float) $targets[$c['key']]['target']] + $c : $c)->all();
        $pilot->update(['name' => $d['name'] ?? $pilot->name, 'weeks' => $d['weeks'] ?? $pilot->weeks, 'criteria' => $criteria]);
    }

    /** @param array<int, string> $groups batch id => pilot|comparison */
    public function setBatches(Pilot $pilot, array $groups): void
    {
        $this->draftOnly($pilot);
        DB::transaction(function () use ($pilot, $groups) {
            $pilot->batches()->delete();
            foreach ($groups as $batchId => $group) {
                PilotBatch::query()->create(['pilot_id' => $pilot->id, 'batch_id' => (int) $batchId, 'group' => $group]);
            }
        });
    }

    /** Starts the pilot: criteria locked, the two papers fixed, the students listed. */
    public function start(Pilot $pilot, User $by, ?CarbonImmutable $on = null): Pilot
    {
        $this->draftOnly($pilot);
        if (! $pilot->batches()->where('group', 'pilot')->exists()) {
            throw ValidationException::withMessages(['pilot' => 'Add at least one batch to the pilot group first.']);
        }
        $on ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        try {
            $baseline = $this->tests->sharedPaper('mini_mock', $pilot->exam);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['pilot' => 'There are not enough checked questions for the starting check yet.']);
        }
        $used = collect($baseline['sections'])->flatMap(fn ($s) => $s['question_ids'])->all();
        $endline = $this->tests->sharedPaper('mini_mock', $pilot->exam, null, $used);
        if ($endline['count'] < $baseline['count']) {
            throw ValidationException::withMessages(['pilot' => 'There are not enough checked questions for two different checks yet ('.$endline['count'].' of '.$baseline['count'].' for the endline).']);
        }
        $baseline['title'] = 'Starting check';
        $endline['title'] = $pilot->weeks.'-week check';
        $pilot->update(['status' => 'running', 'starts_on' => $on->toDateString(), 'locked_at' => now(), 'papers' => compact('baseline', 'endline')]);
        $this->syncStudents($pilot);
        AuditLog::record('pilot.started', $pilot, ['criteria' => $pilot->criteria, 'students' => $pilot->students()->count()]);

        return $pilot;
    }

    /** Students of the pilot's batches join it until the baseline window closes. */
    public function syncStudents(Pilot $pilot): int
    {
        if ($pilot->status !== 'running' || CarbonImmutable::now('Asia/Kolkata')->startOfDay()->gt($pilot->start()->addDays($pilot->window_days - 1))) {
            return 0;
        }
        $added = 0;
        foreach ($pilot->batches()->get() as $pb) {
            foreach (BatchStudent::query()->where('batch_id', $pb->batch_id)->where('status', 'active')->whereNotNull('student_id')->pluck('student_id') as $sid) {
                $row = PilotStudent::query()->firstOrCreate(['pilot_id' => $pilot->id, 'student_id' => $sid], ['group' => $pb->group, 'joined_at' => now()]);
                $added += $row->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $added;
    }

    public function end(Pilot $pilot): void
    {
        $pilot->update(['status' => 'ended', 'ended_at' => now()]);
        AuditLog::record('pilot.ended', $pilot, []);
    }

    private function membership(Student $student): ?PilotStudent
    {
        return PilotStudent::query()->with('pilot.exam')->where('student_id', $student->id)
            ->whereHas('pilot', fn ($q) => $q->where('status', 'running'))->latest('id')->first();
    }

    /** What the app shows: the check that is open, and the feedback form when it is time. */
    public function forStudent(Student $student): array
    {
        $m = $this->membership($student);
        if (! $m) {
            return ['pilot' => null];
        }
        $p = $m->pilot;
        $kind = $p->openCheck();
        $attempt = $kind ? TestAttempt::query()->find($kind === 'baseline' ? $m->baseline_attempt_id : $m->endline_attempt_id) : null;
        $paper = $kind ? $p->papers[$kind] : null;
        $answered = PilotFeedback::query()->where('pilot_id', $p->id)->whereIn('respondent', ["student:{$student->id}", "parent:{$student->id}"])->pluck('role')->all();

        return [
            'pilot' => ['id' => $p->id, 'name' => $p->name, 'demo' => $p->demo],
            'check' => $kind ? [
                'kind' => $kind, 'title' => $paper['title'], 'minutes' => $paper['minutes'], 'questions' => $paper['count'],
                'state' => ! $attempt ? 'due' : ($attempt->status === 'submitted' ? 'done' : 'in_progress'), 'attempt_id' => $attempt?->id,
                'closes_on' => ($kind === 'baseline' ? $p->start() : $p->endlineOn())->addDays($p->window_days - 1)->toDateString(),
            ] : null,
            'feedback' => $p->feedbackOpen() && ! in_array('student', $answered, true) ? ['questions' => self::QUESTIONS['student']] : null,
            'parent_link' => $p->feedbackOpen() && ! in_array('parent', $answered, true) ? $this->parentLink($p, $student) : null,
        ];
    }

    /** Starts (or resumes) the open check, on the paper fixed for the whole pilot. */
    public function startCheck(Student $student): TestAttempt
    {
        $m = $this->membership($student);
        $kind = $m?->pilot->openCheck();
        if (! $kind) {
            throw ValidationException::withMessages(['check' => 'There is no check open right now.']);
        }
        $col = "{$kind}_attempt_id";
        if ($m->{$col} && ($existing = TestAttempt::query()->find($m->{$col}))) {
            return $existing;
        }
        $paper = $m->pilot->papers[$kind];

        return DB::transaction(function () use ($student, $m, $kind, $col, $paper) {
            $attempt = $this->tests->startFixed($student, 'mini_mock', $m->pilot->exam, null, $paper, ['pilot_check' => $kind, 'pilot_id' => $m->pilot_id]);
            $attempt->update(['started_at' => now(), 'deadline_at' => now()->addMinutes($paper['minutes'])]);
            $m->update([$col => $attempt->id]);

            return $attempt;
        });
    }

    public function parentLink(Pilot $pilot, Student $student): string
    {
        return URL::temporarySignedRoute('pilot.parent', $pilot->endlineOn()->addDays($pilot->window_days)->endOfDay(), ['pilot' => $pilot->id, 'student' => $student->id]);
    }

    public function feedback(Pilot $pilot, string $role, string $respondent, array $scores, ?string $comment): PilotFeedback
    {
        if (! $pilot->feedbackOpen()) {
            throw ValidationException::withMessages(['feedback' => 'Feedback for this pilot is not open.']);
        }
        $keys = array_keys(self::QUESTIONS[$role]);
        $clean = collect($keys)->mapWithKeys(fn ($k) => [$k => (int) ($scores[$k] ?? 0)]);
        if ($clean->contains(fn ($v) => $v < 1 || $v > 5)) {
            throw ValidationException::withMessages(['scores' => 'Answer each question from 1 to 5.']);
        }

        return PilotFeedback::query()->updateOrCreate(['pilot_id' => $pilot->id, 'respondent' => $respondent],
            ['role' => $role, 'scores' => $clean->all(), 'comment' => $comment ? mb_substr(trim($comment), 0, 500) : null]);
    }

    /** Running pilots that include this lecturer's batches, with feedback open and not yet given. */
    public function forLecturer(User $u): array
    {
        $batches = DB::table('batch_faculty')->where('user_id', $u->id)->pluck('batch_id');

        return Pilot::query()->where('status', 'running')->whereIn('id', PilotBatch::query()->whereIn('batch_id', $batches)->select('pilot_id'))->get()
            ->filter(fn (Pilot $p) => $p->feedbackOpen() && ! PilotFeedback::query()->where('pilot_id', $p->id)->where('respondent', "user:{$u->id}")->exists())
            ->map(fn (Pilot $p) => ['id' => $p->id, 'name' => $p->name, 'questions' => self::QUESTIONS['lecturer']])->values()->all();
    }

    /** For HQ: progress of a running pilot (counts only). */
    public function progress(Pilot $pilot): array
    {
        $rows = $pilot->students()->with(['baseline:id,status', 'endline:id,status'])->get();
        $by = fn ($g) => $rows->where('group', $g);
        $count = fn ($g, $rel) => $by($g)->filter(fn ($r) => $r->{$rel}?->status === 'submitted')->count();

        return collect(['pilot', 'comparison'])->mapWithKeys(fn ($g) => [$g => ['students' => $by($g)->count(), 'baseline' => $count($g, 'baseline'), 'endline' => $count($g, 'endline')]])->all()
            + ['feedback' => $pilot->feedback()->get()->groupBy('role')->map->count()->all()];
    }

    public function batchOptions(): array
    {
        return Batch::query()->with('partner:id,name')->where('active', true)->orderBy('partner_id')->get()
            ->map(fn (Batch $b) => ['id' => $b->id, 'name' => $b->name, 'college' => $b->partner?->name, 'exam_choice' => $b->exam_choice, 'students' => count($b->activeStudentIds())])->all();
    }
}
