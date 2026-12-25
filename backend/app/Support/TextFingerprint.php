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

    /** The text with every number replaced: "a 20 m drop" and "a 45 m drop" share one skeleton. */
    public static function skeleton(string $text): string
    {
        $t = preg_replace('/\d+(?:[.,]\d+)*/u', '#', self::normalise($text)) ?? '';

        return hash('sha256', preg_replace('/(# ?)+/', '# ', $t) ?? '');
    }

    public const MINHASH = 64;

    public const BANDS = 16;

    /**
     * MinHash LSH buckets (16 bands of 4): two texts with three-word-shingle similarity of about 0.8
     * share a bucket with near certainty; unrelated texts almost never do.
     *
     * @return list<string> one bucket per band
     */
    public static function bands(string $text): array
    {
        $shingles = array_keys(self::shingles($text));
        if ($shingles === []) {
            return [];
        }
        $sig = array_fill(0, self::MINHASH, PHP_INT_MAX);
        foreach ($shingles as $sh) {
            $base = crc32($sh);
            $alt = crc32(strrev($sh)) | 1;
            for ($i = 0; $i < self::MINHASH; $i++) {
                $h = ($base + $i * $alt) & 0xFFFFFFFF;
                if ($h < $sig[$i]) {
                    $sig[$i] = $h;
                }
            }
        }
        $rows = intdiv(self::MINHASH, self::BANDS);

        return array_map(fn ($b) => substr(md5(implode('.', array_slice($sig, $b * $rows, $rows))), 0, 16), range(0, self::BANDS - 1));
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
