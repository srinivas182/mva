<?php

namespace App\Support;

/** Sprint 16A: a small deterministic random generator (xorshift64*), so a template's variant n is the same every time. */
final class SeededRandom
{
    private int $state;

    public function __construct(string $seed)
    {
        $this->state = (int) hexdec(substr(hash('sha256', $seed), 0, 15)) ?: 88172645463325252;
    }

    /** A float in [0, 1). */
    public function next(): float
    {
        $x = $this->state;
        $x ^= ($x << 13) & PHP_INT_MAX;
        $x ^= $x >> 7;
        $x ^= ($x << 17) & PHP_INT_MAX;
        $this->state = $x & PHP_INT_MAX ?: 88172645463325252;

        return ($this->state % 1000003) / 1000003;
    }

    public function int(int $min, int $max): int
    {
        return $min + (int) floor($this->next() * ($max - $min + 1));
    }

    /** @template T @param list<T> $items @return list<T> */
    public function shuffle(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}
