<?php

namespace App\Services\College;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\BatchTest;
use App\Models\Exam;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\TestResponse;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Tests;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 10B: batch tests. A lecturer sets a chapter test or mini mock open in a time window; each
 * student gets their own paper from the same rules (unseen questions first), marked automatically.
 * Results show the batch as a question-by-question heatmap and each student on their own page.
 */
class BatchTests
{
    public function __construct(private readonly Tests $tests) {}

    public function create(User $faculty, Batch $batch, array $d): BatchTest
    {
        $exam = Exam::query()->findOrFail($d['exam_id']);
        $unit = $d['kind'] === 'chapter' ? Unit::query()->findOrFail($d['unit_id']) : null;
        if ($unit && ! app(Faculty::class)->units($faculty, $batch)->contains('id', $unit->id)) {
            throw ValidationException::withMessages(['unit_id' => 'Choose a chapter you teach in this batch.']);
        }
        $t = BatchTest::query()->create([
            'batch_id' => $batch->id, 'kind' => $d['kind'], 'exam_id' => $exam->id, 'unit_id' => $unit?->id,
            'title' => $d['title'] ?: ($unit ? "Class test: {$unit->title}" : "Class mini mock ({$exam->name})"),
            'opens_at' => $d['opens_at'], 'closes_at' => $d['closes_at'], 'created_by' => $faculty->id,
        ]);
        AuditLog::record('batch.test_set', $t, [], 'user', $faculty->id);

        return $t;
    }

    /** @return list<array<string, mixed>> the student's batch tests: upcoming, open now, and the last closed ones */
    public function forStudent(Student $student): array
    {
        $batchIds = BatchStudent::query()->where('student_id', $student->id)->where('status', 'active')->pluck('batch_id');
        $mine = TestAttempt::query()->where('student_id', $student->id)->whereNotNull('batch_test_id')->get()->keyBy('batch_test_id');

        return BatchTest::query()->with('batch:id,name')->whereIn('batch_id', $batchIds)->where('closes_at', '>=', now()->subDays(14))->orderBy('opens_at')->get()
            ->map(fn (BatchTest $t) => ['id' => $t->id, 'title' => $t->title, 'batch' => $t->batch->name, 'state' => $t->state(),
                'opens_at' => $t->opens_at->toIso8601String(), 'closes_at' => $t->closes_at->toIso8601String(),
                'attempt_id' => $mine[$t->id]->id ?? null, 'done' => ($mine[$t->id]->status ?? null) === 'submitted'])->all();
    }

    public function start(Student $student, BatchTest $t): TestAttempt
    {
        abort_unless(BatchStudent::query()->where('student_id', $student->id)->where('batch_id', $t->batch_id)->where('status', 'active')->exists(), 404);
        if ($t->state() !== 'open') {
            throw ValidationException::withMessages(['test' => $t->state() === 'upcoming' ? 'This class test has not opened yet.' : 'This class test has closed.']);
        }
        $existing = TestAttempt::query()->where('student_id', $student->id)->where('batch_test_id', $t->id)->first();
        if ($existing) {
            return $existing;
        }
        $attempt = $this->tests->start($student, $t->kind, $t->exam, $t->unit);
        $attempt->update(['batch_test_id' => $t->id, 'deadline_at' => min($attempt->deadline_at, $t->closes_at)]);

        return $attempt;
    }

    /** The batch's results: no names, a question-by-question heatmap and the spread of scores. */
    public function results(BatchTest $t): array
    {
        $attempts = TestAttempt::query()->where('batch_test_id', $t->id)->where('status', 'submitted')->get();
        $students = count($t->batch->activeStudentIds());
        $pct = $attempts->map(fn ($a) => $a->max_score ? round(100 * max(0, $a->score) / $a->max_score) : 0);
        $byQuestion = TestResponse::query()->with('question:id,stem')->whereIn('test_attempt_id', $attempts->pluck('id'))->get()->groupBy('question_id')
            ->map(fn ($g) => ['stem' => (string) $g->first()->question?->stem, 'answered' => $g->whereNotNull('answer')->count(), 'right' => $g->where('correct', true)->count()])
            ->filter(fn ($q) => $q['answered'] > 0)->sortBy(fn ($q) => $q['right'] / $q['answered'])->values()->take(30)->all();

        return [
            'title' => $t->title, 'state' => $t->state(), 'taken' => $attempts->count(), 'students' => $students,
            'spread' => ['0–39%' => $pct->filter(fn ($p) => $p < 40)->count(), '40–59%' => $pct->filter(fn ($p) => $p >= 40 && $p < 60)->count(),
                '60–79%' => $pct->filter(fn ($p) => $p >= 60 && $p < 80)->count(), '80–100%' => $pct->filter(fn ($p) => $p >= 80)->count()],
            'questions' => $byQuestion,
        ];
    }
}
