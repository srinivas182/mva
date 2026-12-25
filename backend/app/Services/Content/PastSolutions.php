<?php

namespace App\Services\Content;

use App\Models\AuditLog;
use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\Student;
use App\Models\Unit;
use App\Services\AiMediaClient;
use App\Services\Learning\Tests;
use App\Services\Media\SolveScene;
use Illuminate\Support\Collection;

/**
 * Sprint 20C: past-paper video solutions. MVA writes its own worked solution for each tagged past
 * question (never a coaching institute's), checked against NTA's key; one that disagrees waits for HQ.
 * Students open a chapter's real past questions and watch a short solve-with-me board video for each.
 */
class PastSolutions
{
    public const TEACHERS = ['Physics' => 'Kanad', 'Chemistry' => 'Nagarjuna', 'Biology' => 'Sushruta', 'Botany' => 'Sushruta', 'Zoology' => 'Sushruta', 'Mathematics' => 'Bhaskara'];

    public function __construct(private readonly AiMediaClient $ai, private readonly SolveScene $scenes, private readonly Tests $tests) {}

    /** Writes the solution for one question. Without NTA's key there is nothing to check against. */
    public function draft(PastQuestion $q): PastQuestion
    {
        if (! $q->answer || $q->needs_review) {
            return $q;
        }
        $q->loadMissing('paper.exam', 'topic.unit.subject');
        $out = $this->ai->pastSolve([
            'exam' => $q->paper->exam->name, 'subject' => $q->topic?->unit?->subject?->name ?? 'Science',
            'stem' => mb_substr($q->stem, 0, 4000), 'options' => array_values(array_slice($q->options ?? [], 0, 6)),
            'answer' => (string) $q->answer, 'concept' => (string) $q->concept,
        ]);
        $steps = array_values(array_filter(array_map(fn ($s) => mb_substr(trim((string) $s), 0, 160), $out['steps'] ?? [])));
        $q->update([
            'solution_steps' => $steps, 'solution_trap' => mb_substr(trim((string) ($out['trap'] ?? '')), 0, 300) ?: null,
            'solution_status' => ($out['agrees_with_key'] ?? false) && count($steps) >= 2 ? 'ready' : 'needs_review',
        ]);

        return $q;
    }

    /** Questions of a paper still without a solution (tagged, key present, not waiting for HQ). */
    public function pending(PastPaper $paper): Collection
    {
        return $paper->questions()->whereNotNull('answer')->where('needs_review', false)->whereNull('solution_status')->pluck('id');
    }

    public function approve(PastQuestion $q, array $steps, ?string $trap, int $actorId): void
    {
        $q->update(['solution_steps' => array_values(array_filter(array_map('trim', $steps))), 'solution_trap' => $trap ?: null, 'solution_status' => 'ready']);
        AuditLog::record('past_solution.approved', $q, [], 'user', $actorId);
    }

    /** A chapter's real past questions for the student's exams, newest paper first. */
    public function forUnit(Student $student, Unit $unit): array
    {
        $exams = $this->tests->exams($student)->pluck('id');

        return PastQuestion::query()->with('paper:id,exam_id,year,session', 'paper.exam:id,name', 'topic:id,unit_id,title')
            ->whereHas('topic', fn ($t) => $t->where('unit_id', $unit->id))
            ->whereHas('paper', fn ($p) => $p->whereIn('exam_id', $exams))
            ->where('needs_review', false)->get()
            ->sortByDesc(fn ($q) => [$q->paper->year, $q->number])->values()
            ->map(fn (PastQuestion $q) => [
                'id' => $q->id, 'exam' => $q->paper->exam->name, 'year' => $q->paper->year, 'session' => $q->paper->session, 'number' => $q->number,
                'topic' => $q->topic->title, 'stem' => $q->stem, 'options' => $q->options ?? [], 'answer' => $q->answer,
                'video' => $q->solution_status === 'ready',
            ])->all();
    }

    public function scene(PastQuestion $q): array
    {
        abort_unless($q->solution_status === 'ready', 404);
        $q->loadMissing('topic.unit.subject', 'paper');
        $teacher = self::TEACHERS[$q->topic?->unit?->subject?->name ?? ''] ?? 'Gargi';

        return [
            'title' => "{$q->paper->year} · Q{$q->number}", 'teacher' => $teacher,
            'scenes' => $this->scenes->build($q->stem, $q->options ?? [], $q->solution_steps ?? [], $q->solution_trap, $teacher),
            'ai_note' => true,
        ];
    }
}
