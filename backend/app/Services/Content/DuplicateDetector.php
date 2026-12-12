<?php

namespace App\Services\Content;

use App\Enums\ReviewStatus;
use App\Models\PastQuestion;
use App\Models\Question;
use App\Support\TextFingerprint;

/**
 * Finds near-duplicates of a question among the topic's other questions (so students never
 * see the same question twice) and among official past questions (so MVA never copies them).
 */
class DuplicateDetector
{
    public const QUESTION_THRESHOLD = 0.8;

    public const PAST_PAPER_THRESHOLD = 0.7;

    /** @return array{passed: bool, similar_to: ?array{type: string, id: int, score: float}} */
    public function check(Question $question): array
    {
        $text = $question->comparableText();
        $best = null;

        $siblings = Question::query()
            ->where('topic_id', $question->topic_id)
            ->whereKeyNot($question->getKey())
            ->where('status', '!=', ReviewStatus::Rejected)
            ->get(['id', 'stem', 'options', 'fingerprint']);
        foreach ($siblings as $other) {
            $score = $other->fingerprint === $question->fingerprint ? 1.0 : TextFingerprint::similarity($text, $other->comparableText());
            if ($score >= self::QUESTION_THRESHOLD && (! $best || $score > $best['score'])) {
                $best = ['type' => 'question', 'id' => $other->id, 'score' => round($score, 3)];
            }
        }

        $past = PastQuestion::query()->where('topic_id', $question->topic_id)->get(['id', 'stem', 'options']);
        foreach ($past as $p) {
            $score = TextFingerprint::similarity($text, $p->stem.' '.implode(' ', $p->options ?? []));
            if ($score >= self::PAST_PAPER_THRESHOLD && (! $best || $score > $best['score'])) {
                $best = ['type' => 'past_question', 'id' => $p->id, 'score' => round($score, 3)];
            }
        }

        return ['passed' => $best === null, 'similar_to' => $best];
    }
}
