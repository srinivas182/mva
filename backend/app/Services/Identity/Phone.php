<?php

namespace App\Services\Identity;

/** Indian mobile numbers in E.164 (+91 and 10 digits starting 6–9). */
final class Phone
{
    public static function normalise(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? '+91'.$digits : null;
    }

    /** +91 98•••••210 for screens and logs. */
    public static function mask(string $e164): string
    {
        return substr($e164, 0, 5).'•••••'.substr($e164, -3);
    }
}
