<?php

namespace App\Services\Content;

use App\Models\Question;
use App\Services\AiMediaClient;
use Throwable;

/**
 * Runs every automatic check on a question and stores the results for the reviewer:
 * independent solve (a second AI solve without the answer key), duplicate, in-syllabus and
 * reading level. A failed answer, duplicate or syllabus check flags the question (flagged questions
 * come first in review); reading level is advice and never counts as a failure.
 */
class QuestionChecker
{
    public function __construct(
        private readonly AiMediaClient $ai,
        private readonly DuplicateDetector $duplicates,
    ) {}

    public function run(Question $question): Question
    {
        $context = $question->topic->aiContext();
        $checks = [];

        $checks['independent_solve'] = $this->safely(function () use ($context, $question) {
            $r = $this->ai->solve($context, $question->toAi());

            return ['passed' => (bool) $r['matches_key'], 'answer' => $r['answer'], 'expected' => $r['expected'], 'reasoning' => $r['reasoning'] ?? ''];
        });

        $checks['duplicate'] = $this->duplicates->check($question);

        $checks['syllabus'] = $this->safely(function () use ($context, $question) {
            $r = $this->ai->syllabusCheck($context, $question->stem.' '.implode(' ', $question->solution_steps ?? []));

            return ['passed' => (bool) $r['in_syllabus'], 'reason' => $r['reason']];
        });

        $checks['readability'] = $this->advice(function () use ($question) {
            $r = $this->ai->readability($question->stem.' '.implode(' ', $question->hints ?? []).' '.implode(' ', $question->solution_steps ?? []));

            // Advice only: science words lower the score, so it never counts as a failure.
            return ['passed' => true, 'advisory' => true, 'tips' => $r['issues'], 'reading_ease' => $r['flesch_reading_ease']];
        });

        $question->forceFill([
            'checks' => $checks + ['checked_at' => now()->toIso8601String()],
            'flagged' => collect($checks)->except('readability')->contains(fn ($c) => ! $c['passed']),
        ])->saveQuietly();

        return $question;
    }

    /** Reading level is advice; if it cannot run it is simply left out. */
    private function advice(callable $check): array
    {
        try {
            return $check();
        } catch (Throwable) {
            return ['passed' => true, 'advisory' => true, 'tips' => [], 'reading_ease' => null];
        }
    }

    /** A check that could not run counts as failed so a person looks at the question. */
    private function safely(callable $check): array
    {
        try {
            return $check();
        } catch (Throwable $e) {
            return ['passed' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }
}
