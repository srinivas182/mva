<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in (Sprint 8C): a 6-digit code from an authenticator app (Google Authenticator,
 * Microsoft Authenticator …) after the password. Required for HQ and experts in production.
 * A code works once (no replay), with one 30-second step of clock drift allowed. Eight one-time
 * recovery codes, stored hashed, let a person in if they lose their phone.
 */
class TwoFactor
{
    public function __construct(private readonly Google2FA $g = new Google2FA) {}

    public static function required(): bool
    {
        return (bool) config('mva.require_two_factor');
    }

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** Starts set-up with a new secret (not active until a code confirms it). */
    public function start(User $user): string
    {
        $secret = $this->g->generateSecretKey(32);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return $secret;
    }

    public function qrSvg(User $user): string
    {
        $url = $this->g->getQRCodeUrl('Mayura Virtual Academy HQ', $user->email, (string) $user->two_factor_secret);

        return (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);
    }

    /** Confirms set-up with a first code; returns the recovery codes to show once. */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || ! $this->check($user, $code)) {
            return null;
        }
        $codes = $this->newRecoveryCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        AuditLog::record('user.two_factor_on', $user, [], 'user', $user->id);

        return $codes;
    }

    /** A code from the app, or a one-time recovery code. */
    public function verify(User $user, ?string $code, ?string $recovery): bool
    {
        if ($code !== null && $code !== '' && self::enabled($user)) {
            return $this->check($user, $code);
        }
        if ($recovery !== null && $recovery !== '') {
            $left = (array) $user->two_factor_recovery_codes;
            foreach ($left as $i => $hash) {
                if (Hash::check(strtoupper(trim($recovery)), $hash)) {
                    unset($left[$i]);
                    $user->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();
                    AuditLog::record('user.recovery_code_used', $user, ['left' => count($left)], 'user', $user->id);

                    return true;
                }
            }
        }

        return false;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        AuditLog::record('user.two_factor_off', $user, [], 'user', $user->id);
    }

    /** @return list<string> shown once; only hashes are kept */
    public function newRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, 8))->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes)])->save();

        return $codes;
    }

    private function check(User $user, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== 6) {
            return false;
        }
        $key = "2fa-last:{$user->id}";
        $step = $this->g->verifyKeyNewer((string) $user->two_factor_secret, $code, Cache::get($key), 1);
        if ($step === false) {
            return false;
        }
        Cache::put($key, $step === true ? $this->g->getTimestamp() : $step, 300); // the same code cannot be used twice

        return true;
    }
}
