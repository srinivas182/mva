<?php

namespace App\Services\Media;

/**
 * Sprint 20C: a short solve-with-me board video built from worked steps, with no AI cost: the
 * question on a slide, the working revealed line by line on the board, and the trap last. Used for
 * real past-paper questions and for every question in a submitted test's review.
 */
class SolveScene
{
    /** @return list<array{title: string, narration: string, doc: array}> */
    public function build(string $stem, array $options, array $steps, ?string $trap, string $teacher): array
    {
        // Long plain-text steps are wrapped onto two board lines so the board text stays large on a phone.
        $steps = array_values(array_filter(array_map(fn ($s) => trim((string) $s), $steps)));
        $board = [];
        foreach ($steps as $step) {
            $isMath = (bool) preg_match('/\\\\frac|\^|_\{/', $step);
            foreach ($isMath || mb_strlen($step) <= 38 ? [$step] : explode("\n", wordwrap($step, 38, "\n", true)) as $line) {
                $board[] = $line;
            }
        }
        $board = array_slice($board, 0, 9);
        // The stem is wrapped into short lines so the slide stays readable on a phone (no tiny text).
        $lines = explode("\n", wordwrap(trim(preg_replace('/\s+/', ' ', $stem)), 42, "\n", true));
        if (count($lines) > 4) {
            $lines = array_slice($lines, 0, 4);
            $lines[3] .= ' …';
        }
        $bullets = array_merge($lines,
            array_map(fn ($o, $i) => '('.chr(65 + $i).') '.mb_strimwidth((string) $o, 0, 40, '…'), array_slice($options, 0, 4), array_keys(array_slice($options, 0, 4))));
        $scenes = [[
            'title' => 'The question',
            'narration' => "{$teacher}: read it once. What is given, and what is asked?",
            'doc' => $this->doc(4 + 2.2 * count($bullets), [$this->slide('The question', $bullets)]),
        ], [
            'title' => 'Solve with me',
            'narration' => 'One line at a time. Say each step before it appears.',
            'doc' => $this->doc(2 + 2.4 * count($board), [$this->board('Solve with me', $board)]),
        ]];
        if ($trap) {
            $scenes[] = ['title' => 'The trap', 'narration' => $trap, 'doc' => $this->doc(8, [$this->slide('Where students slip', [$trap])])];
        }

        return $scenes;
    }

    private function doc(float $duration, array $objects): array
    {
        return ['version' => 1, 'duration' => round(min(40, max(6, $duration)), 1), 'background' => '#0B2F3A', 'camera' => 'front', 'objects' => $objects, 'events' => []];
    }

    private function slide(string $title, array $bullets): array
    {
        return ['id' => 'slide', 'kind' => 'slide', 'title' => $title, 'width' => 5.6, 'position' => [0, 0.6, 0],
            'bullets' => array_map(fn ($b, $i) => ['t' => 0.6 + $i * 2.2, 'text' => $b], $bullets, array_keys($bullets))];
    }

    private function board(string $title, array $steps): array
    {
        return ['id' => 'board', 'kind' => 'board', 'title' => $title, 'width' => 4.8, 'position' => [0, 0.8, 0],
            'steps' => array_map(fn ($b, $i) => array_filter([
                't' => 0.8 + $i * 2.4, 'text' => $b, 'math' => preg_match('/\\\\frac|\^|_\{/', $b) ? true : null,
                'highlight' => $i === count($steps) - 1 ? true : null,
            ]), $steps, array_keys($steps))];
    }
}
