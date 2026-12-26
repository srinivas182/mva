<?php

namespace App\Services\Languages;

use App\Models\AppSetting;

/**
 * Sprint 24A: the languages MVA speaks. English and Kannada at launch; HQ adds more later
 * (Sprint 24D), stored in the "languages.extra" setting as [{code, name, published}].
 */
class Languages
{
    public const BUILT_IN = ['en' => 'English', 'kn' => 'ಕನ್ನಡ'];

    /** @return array<string, string> code => name, for every language students may choose */
    public static function available(): array
    {
        $extra = collect((array) AppSetting::get('languages.extra', []))
            ->filter(fn ($l) => is_array($l) && ($l['published'] ?? false) && isset($l['code'], $l['name']))
            ->mapWithKeys(fn ($l) => [(string) $l['code'] => (string) $l['name']])->all();

        return self::BUILT_IN + $extra;
    }

    public static function supports(?string $code): bool
    {
        if ($code === null || $code === '') {
            return false;
        }
        if (array_key_exists($code, self::BUILT_IN)) {
            return true; // no database needed (the health check runs even when the database is down)
        }
        try {
            return array_key_exists($code, self::available());
        } catch (\Throwable) {
            return false;
        }
    }

    /** The first language in an Accept-Language header that MVA speaks, or null. */
    public static function fromHeader(?string $header): ?string
    {
        foreach (explode(',', (string) $header) as $part) {
            $code = strtolower(trim(explode(';', $part)[0]));
            $code = explode('-', $code)[0];
            if ($code !== '' && self::supports($code)) {
                return $code;
            }
        }

        return null;
    }
}
