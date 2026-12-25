<?php

namespace App\Services\Learning;

use App\Models\NcertRef;
use App\Models\PastQuestion;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Models\Unit;
use App\Services\Content\Publishing;
use Illuminate\Support\Collection;

/**
 * Sprint 19D: NCERT line-by-line. Questions and past questions carry approved NCERT references
 * (page and lines, never the text). "NCERT lines asked before" practice serves questions whose lines
 * overlap lines that past papers already asked, most-asked lines first, from recall (L1) up to
 * statement and assertion–reason (L4–L5).
 */
class Ncert
{
    public const SIZE = 15;

    /** The approved reference of a question, as a short label for "Read in your NCERT". */
    public static function refFor(Question $q): ?array
    {
        $ref = NcertRef::query()->where('linkable_type', Question::class)->where('linkable_id', $q->id)->where('status', 'approved')->first();

        return $ref ? ['label' => $ref->label(), 'book' => $ref->book, 'page' => $ref->page, 'lines' => [$ref->line_from, $ref->line_to]] : null;
    }

    /** Approved references of past questions from the chapter. */
    public function askedBefore(Unit $unit): Collection
    {
        $ids = PastQuestion::query()->whereIn('topic_id', $unit->topics()->pluck('id'))->pluck('id');

        return NcertRef::query()->where('linkable_type', PastQuestion::class)->whereIn('linkable_id', $ids)->where('status', 'approved')->get();
    }

    /** @return list<int> question ids, lines asked most often first, easier levels first within a line */
    public function queue(Student $student, Unit $unit): array
    {
        $asked = $this->askedBefore($unit);
        if ($asked->isEmpty()) {
            return [];
        }
        $questionIds = Question::query()->whereIn('topic_id', $unit->topics()->pluck('id'))->tap(fn ($q) => Publishing::questions($q))->pluck('id');
        $refs = NcertRef::query()->where('linkable_type', Question::class)->whereIn('linkable_id', $questionIds)->where('status', 'approved')->get();
        $seen = PracticeAttempt::query()->where('student_id', $student->id)->where('correct', true)->pluck('question_id')->flip();
        $levels = Question::query()->whereIn('id', $refs->pluck('linkable_id'))->pluck('level', 'id');

        return $refs->map(fn (NcertRef $r) => ['id' => $r->linkable_id, 'times' => $asked->filter(fn (NcertRef $a) => $a->overlaps($r))->count(), 'level' => (int) ($levels[$r->linkable_id] ?? 3)])
            ->filter(fn ($x) => $x['times'] > 0 && ! $seen->has($x['id']))
            ->sortBy([['times', 'desc'], ['level', 'asc']])->unique('id')->take(self::SIZE)->pluck('id')->values()->all();
    }

    /** How many past-paper lines are tagged in the chapter (the practice tile shows it). */
    public function summary(Unit $unit): array
    {
        $asked = $this->askedBefore($unit);

        return ['lines_asked' => $asked->unique(fn ($r) => "{$r->book}:{$r->page}:{$r->line_from}")->count(), 'ready' => $asked->isNotEmpty()];
    }
}
