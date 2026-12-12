<?php

namespace App\Services\Content;

use App\Models\Topic;
use App\Support\TextFingerprint;

/**
 * Counts how often each pattern appeared in tagged past questions, so the pattern catalogue
 * shows what the examiner asks most and what has never been asked yet.
 */
class PatternStats
{
    public const MATCH_SCORE = 0.34;

    public static function refreshForTopic(Topic $topic): void
    {
        $past = $topic->pastQuestions()->whereNotNull('pattern_name')->pluck('pattern_name');
        foreach ($topic->patterns as $pattern) {
            $frequency = $past->filter(fn ($name) => self::matches($pattern->name, $name))->count();
            $pattern->update([
                'past_frequency' => $frequency,
                // Once past papers are tagged they are the evidence; before that keep the AI's view.
                'seen_in_past_papers' => $past->isEmpty() ? $pattern->seen_in_past_papers : $frequency > 0,
            ]);
        }
    }

    public static function matches(string $patternName, string $tagged): bool
    {
        $a = TextFingerprint::shingles($patternName, 1);
        $b = TextFingerprint::shingles($tagged, 1);
        if ($a === [] || $b === []) {
            return false;
        }
        $i = count(array_intersect_key($a, $b));

        return $i / (count($a) + count($b) - $i) >= self::MATCH_SCORE;
    }
}
