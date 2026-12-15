<?php

namespace App\Services\Wellbeing;

use App\Models\AppSetting;
use Carbon\CarbonImmutable;

/**
 * Sprint 12B: words that always mean a student may be at risk, checked on our side as well as by
 * the AI (we never rely on the model alone). English and common Hinglish.
 */
final class Safety
{
    public const CRISIS = ['suicide', 'kill myself', 'end my life', 'want to die', 'wanna die', "don't want to live", 'dont want to live', 'no reason to live',
        'better off dead', 'hurt myself', 'harm myself', 'self harm', 'self-harm', 'cut myself', 'hang myself', 'jump off', 'overdose', 'khudkushi',
        'aatmahatya', 'atmahatya', 'marna chahta', 'marna chahti', 'mar jaana', 'mar jana', 'jeena nahi', 'jina nahi', 'someone is hurting me', 'he hits me', 'she hits me'];

    public const CONCERN = ['hopeless', 'worthless', "can't cope", 'cant cope', 'panic', "can't sleep", 'cant sleep', 'crying', 'so alone', 'depressed', 'give up'];

    public const DEFAULTS = ['saathi_on' => true, 'response_minutes' => 15, 'hours_start' => '08:00', 'hours_end' => '22:00', 'overnight' => false,
        'sessions_per_month' => 2, 'saathi_daily_limit' => 60, 'keep_days' => 30, 'keep_flagged_days' => 90];

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) AppSetting::get('wellbeing.settings', []), self::DEFAULTS));
    }

    /** @return string none, concern or crisis */
    public static function assess(string $text): string
    {
        $t = mb_strtolower($text);
        foreach (self::CRISIS as $w) {
            if (str_contains($t, $w)) {
                return 'crisis';
            }
        }
        foreach (self::CONCERN as $w) {
            if (str_contains($t, $w)) {
                return 'concern';
            }
        }

        return 'none';
    }

    /** Inside counsellor call-back hours (India time)? */
    public static function inHours(?\DateTimeInterface $at = null): bool
    {
        $s = self::settings();
        $now = CarbonImmutable::instance($at ?? now())->setTimezone('Asia/Kolkata')->format('H:i');

        return $now >= $s['hours_start'] && $now < $s['hours_end'];
    }
}
