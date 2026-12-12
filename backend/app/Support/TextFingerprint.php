<?php

namespace App\Support;

/**
 * Text normalisation for duplicate detection: an exact fingerprint plus word-shingle
 * similarity, so reworded copies are caught as well as identical ones.
 */
final class TextFingerprint
{
    public static function normalise(string $text): string
    {
        $text = mb_strtolower(strip_tags($text));
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    public static function hash(string $text): string
    {
        return hash('sha256', self::normalise($text));
    }

    /** @return array<string, true> three-word shingles (or single words for very short texts) */
    public static function shingles(string $text, int $size = 3): array
    {
        $words = array_values(array_filter(explode(' ', self::normalise($text))));
        if (count($words) < $size) {
            return array_fill_keys($words, true);
        }
        $out = [];
        for ($i = 0; $i <= count($words) - $size; $i++) {
            $out[implode(' ', array_slice($words, $i, $size))] = true;
        }

        return $out;
    }

    public static function similarity(string $a, string $b): float
    {
        $sa = self::shingles($a);
        $sb = self::shingles($b);
        if ($sa === [] || $sb === []) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($sa, $sb));

        return $intersection / (count($sa) + count($sb) - $intersection);
    }
}
