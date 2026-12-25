<?php

namespace App\Services\Contributions;

use App\Support\Levels;

/**
 * A spreadsheet of questions saved as CSV (Sprint 13A). The first row names the columns:
 * question, a, b, c, d, answer (A, or A,C, or a number), hint, solution, level. Column names are
 * matched loosely ("Option A", "Correct answer", "Explanation" also work). Read exactly; nothing
 * is invented: a row without an answer is marked for the contributor to finish.
 */
class SheetParser
{
    private const ALIASES = [
        'stem' => ['question', 'stem', 'question text'],
        'a' => ['a', 'option a', 'option 1', 'opt a'],
        'b' => ['b', 'option b', 'option 2', 'opt b'],
        'c' => ['c', 'option c', 'option 3', 'opt c'],
        'd' => ['d', 'option d', 'option 4', 'opt d'],
        'answer' => ['answer', 'correct answer', 'key', 'correct', 'ans'],
        'hint' => ['hint', 'hints'],
        'solution' => ['solution', 'explanation', 'worked solution'],
        'level' => ['level', 'difficulty'],
    ];

    /** @return list<array> drafts shaped like the AI service's parse result */
    public static function csv(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text; // Excel's byte-order mark
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), preg_split('/\r\n|\n|\r/', trim($text)) ?: []);
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $col = [];
        foreach (self::ALIASES as $key => $names) {
            foreach ($header as $i => $h) {
                if (in_array($h, $names, true)) {
                    $col[$key] = $i;
                    break;
                }
            }
        }
        if (! isset($col['stem'])) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $get = fn (string $k) => isset($col[$k]) ? trim((string) ($row[$col[$k]] ?? '')) : '';
            if ($get('stem') === '') {
                continue;
            }
            $options = [];
            foreach (['a', 'b', 'c', 'd'] as $k) {
                if ($get($k) !== '') {
                    $options[] = ['label' => strtoupper($k), 'text' => $get($k), 'is_correct' => false, 'why_tempting' => null];
                }
            }
            $answer = strtoupper($get('answer'));
            $q = ['stem' => $get('stem'), 'answer_type' => 'single', 'options' => $options, 'numerical_answer' => null, 'tolerance' => null,
                'hints' => $get('hint') !== '' ? [$get('hint')] : [], 'solution_steps' => $get('solution') !== '' ? preg_split('/\s*\|\s*/', $get('solution')) : [],
                'has_figure' => (bool) preg_match('/\b(figure|fig\.|diagram|shown below|as shown)\b/i', $get('stem')), 'needs_review' => false, 'review_reason' => null];
            if ($options) {
                preg_match_all('/\b([A-D])\b/', $answer, $m);
                $right = array_unique($m[1]);
                foreach ($q['options'] as &$o) {
                    $o['is_correct'] = in_array($o['label'], $right, true);
                }
                unset($o);
                $q['answer_type'] = count($right) > 1 ? 'multiple' : 'single';
                if ($right === []) {
                    [$q['needs_review'], $q['review_reason']] = [true, 'No answer given'];
                }
            } elseif (is_numeric($get('answer'))) {
                $q['numerical_answer'] = (float) $get('answer');
                $q['answer_type'] = str_contains($get('answer'), '.') ? 'numerical' : 'integer';
            } else {
                [$q['needs_review'], $q['review_reason']] = [true, 'No options and no numerical answer'];
            }
            $level = (int) $get('level');
            if ($level >= 1 && $level <= Levels::MAX) {
                $q['level'] = $level;
            }
            $out[] = $q;
        }

        return $out;
    }
}
