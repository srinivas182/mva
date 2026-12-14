<?php

namespace App\Services\College;

use App\Models\AppSetting;

/**
 * Sprint 10C (and 10F chat): screens words a person writes to a student before they show.
 * Pressure words (HQ can edit the list), phone numbers and links are held back with the reason,
 * so the writer can put it another way.
 */
class Screen
{
    public const DEFAULT_PRESSURE = ['rank', 'ranking', 'topper', 'fail', 'failed', 'failure', 'useless', 'lazy', 'stupid', 'disappoint',
        'disappointed', 'shame', 'worst', 'behind everyone', 'compare', 'last in class', 'waste'];

    public const DEFAULT_ABUSE = ['idiot', 'dumb', 'shut up', 'loser', 'hate you'];

    /** @return list<string> */
    public static function pressureWords(): array
    {
        return array_values(array_filter(array_map(fn ($w) => mb_strtolower(trim((string) $w)), (array) AppSetting::get('college.pressure_words', self::DEFAULT_PRESSURE))));
    }

    /** @return string|null why it cannot be sent, or null when it is fine */
    public static function check(string $text, bool $abuse = false): ?string
    {
        $lower = mb_strtolower($text);
        if (preg_match('/(?:\+?\d[\s-]?){10,}/', $text)) {
            return 'Phone numbers are not shared here.';
        }
        if (preg_match('~(https?://|www\.|\b[a-z0-9-]+\.(com|in|net|org|io|me|ly|co)\b)~i', $text)) {
            return 'Links are not shared here.';
        }
        foreach (array_merge(self::pressureWords(), $abuse ? self::DEFAULT_ABUSE : []) as $w) {
            if ($w !== '' && preg_match('/\b'.preg_quote($w, '/').'/u', $lower)) {
                return "\"{$w}\" can add pressure or hurt. Please put it another way: what the student did, and one next step.";
            }
        }

        return null;
    }
}
