<?php

namespace App\Services\Exams;

use App\Models\Question;
use App\Services\Learning\DiagnosticEngine;

/**
 * Sprint 21A: one marking engine for every exam pattern. Each section of a blueprint carries its
 * own rule, so a new year's pattern (JEE Advanced changes every year) is an HQ setting, not code.
 *
 * A rule: ['right' => 4, 'wrong' => -1, 'blank' => 0, 'partial' => 'jee-advanced' | null].
 *
 * JEE Advanced partial marking (official 2026 papers, one or more correct):
 *   +4 only if all correct options are chosen and nothing else;
 *   +3 if all four options are correct but only three are chosen;
 *   +2 if three or more are correct but only two are chosen, both correct;
 *   +1 if two or more are correct but only one is chosen, and it is correct;
 *    0 if nothing is chosen; the wrong mark in all other cases.
 */
class Marking
{
    public const PARTIAL_RULES = ['jee-advanced'];

    /** The rule for one section: the section's own, else the paper's. */
    public static function rule(array $paperMarking, ?array $sectionMarking = null): array
    {
        $rule = array_merge(['right' => 4, 'wrong' => -1, 'blank' => 0, 'partial' => null], $paperMarking, $sectionMarking ?? []);
        $rule['partial'] = in_array($rule['partial'], self::PARTIAL_RULES, true) ? $rule['partial'] : null;

        return $rule;
    }

    /**
     * Marks one answer.
     *
     * @return array{marks: int, correct: bool|null, partial: bool, missed: list<string>, extra: list<string>}
     */
    public static function score(Question $q, mixed $value, array $rule): array
    {
        $rule = self::rule($rule);
        $blank = $value === null || $value === '' || $value === [];
        if ($blank) {
            return ['marks' => (int) $rule['blank'], 'correct' => null, 'partial' => false, 'missed' => [], 'extra' => []];
        }
        if ($q->answer_type === 'multiple' && is_array($value)) {
            $chosen = collect($value)->map(fn ($v) => (string) $v)->unique()->sort()->values();
            $right = collect(explode(',', $q->correctKey()))->filter(fn ($v) => $v !== '')->values();
            $extra = $chosen->diff($right)->values()->all();
            $missed = $right->diff($chosen)->values()->all();
            if ($extra === [] && $missed === []) {
                return ['marks' => (int) $rule['right'], 'correct' => true, 'partial' => false, 'missed' => [], 'extra' => []];
            }
            if ($rule['partial'] === 'jee-advanced' && $extra === []) {
                $marks = self::advancedPartial($right->count(), $chosen->count());
                if ($marks !== null) {
                    return ['marks' => $marks, 'correct' => false, 'partial' => true, 'missed' => $missed, 'extra' => []];
                }
            }

            return ['marks' => (int) $rule['wrong'], 'correct' => false, 'partial' => false, 'missed' => $missed, 'extra' => $extra];
        }
        $correct = DiagnosticEngine::isCorrect($q, $value);

        return ['marks' => $correct ? (int) $rule['right'] : (int) $rule['wrong'], 'correct' => $correct, 'partial' => false, 'missed' => [], 'extra' => []];
    }

    /** IIT's partial marks for choosing only correct options, or null when no rule applies. */
    public static function advancedPartial(int $correctCount, int $chosenCount): ?int
    {
        return match (true) {
            $correctCount === 4 && $chosenCount === 3 => 3,
            $correctCount >= 3 && $chosenCount === 2 => 2,
            $correctCount >= 2 && $chosenCount === 1 => 1,
            default => null,
        };
    }

    /**
     * The partial-marking coach after a one-or-more answer: what it scored under IIT's rule and
     * which tick would have changed it. Used in practice and in test review.
     *
     * @return array{marks: int, best: int, missed: list<string>, extra: list<string>, line: string}
     */
    public static function coach(Question $q, mixed $value): array
    {
        $s = self::score($q, $value, ['right' => 4, 'wrong' => -1, 'blank' => 0, 'partial' => 'jee-advanced']);
        $line = match (true) {
            $s['correct'] === null => __('marking.coach.blank'),
            $s['correct'] === true => __('marking.coach.full'),
            $s['extra'] !== [] => trans_choice('marking.coach.extra', count($s['extra']), ['options' => implode(', ', $s['extra'])]),
            default => trans_choice('marking.coach.partial', count($s['missed']), ['marks' => $s['marks'], 'options' => implode(', ', $s['missed'])]),
        };

        return ['marks' => $s['marks'], 'best' => 4, 'missed' => $s['missed'], 'extra' => $s['extra'], 'line' => $line];
    }
}
