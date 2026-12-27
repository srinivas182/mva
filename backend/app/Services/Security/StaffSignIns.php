<?php

namespace App\Services\Security;

use App\Models\StaffDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sprint 26A: staff sign-in protection beyond the 5-a-minute limit per email and IP.
 * - Guessing spread over many networks: 10 wrong passwords for one email in 15 minutes locks that
 *   account for 15 minutes, emails its owner and alerts HQ.
 * - A sign-in from a browser the person has not used before emails them (and HQ, for HQ admins).
 */
class StaffSignIns
{
    public const MAX_FAILURES = 10;

    public const WINDOW_MINUTES = 15;

    private const COOKIE = 'mva_sd';

    public function __construct(private readonly SecurityEvents $events) {}

    private static function key(string $email): string
    {
        return 'security.login_fail.'.hash('sha256', Str::lower(trim($email)));
    }

    /** True while the account (or this email) is locked. */
    public function locked(string $email): bool
    {
        if ((int) Cache::get(self::key($email), 0) >= self::MAX_FAILURES) {
            return true;
        }
        $until = User::query()->where('email', Str::lower(trim($email)))->value('locked_until');

        return $until !== null && now()->lt($until);
    }

    public function failed(string $email, ?string $ip): void
    {
        $key = self::key($email);
        Cache::add($key, 0, now()->addMinutes(self::WINDOW_MINUTES));
        $n = (int) Cache::increment($key);
        if ($n !== self::MAX_FAILURES) {
            return;
        }
        $user = User::query()->where('email', Str::lower(trim($email)))->first();
        if (! $user) {
            $this->events->record('staff.locked', 'warn', $ip, Str::limit($email, 120, ''), ['known' => false]);

            return;
        }
        $user->forceFill(['locked_until' => now()->addMinutes(self::WINDOW_MINUTES)])->save();
        $this->events->record('staff.locked', 'alert', $ip, $user->email, ['user_id' => $user->id]);
        $this->mail($user, 'Your MVA account was locked for 15 minutes',
            'Someone entered the wrong password for your MVA account '.self::MAX_FAILURES." times in a few minutes, so it is locked for 15 minutes.\n\n"
            ."If this was you, wait 15 minutes and try again, or reset your password.\n"
            .'If it was not you, your password has not been shared by us, but please change it once you can sign in, and tell HQ.');
    }

    public function succeeded(User $user, Request $request): void
    {
        Cache::forget(self::key((string) $user->email));
        if ($user->locked_until) {
            $user->forceFill(['locked_until' => null])->save();
        }
        $token = (string) $request->cookie(self::COOKIE);
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            $token = Str::random(40);
        }
        Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 730, '/', null, null, true, false, 'lax'));
        $fingerprint = hash('sha256', $user->id.'|'.$token);
        $label = Str::limit((string) $request->userAgent(), 117);
        $device = StaffDevice::query()->where('user_id', $user->id)->where('fingerprint', $fingerprint)->first();
        if ($device) {
            $device->update(['last_seen_at' => now(), 'ip' => $request->ip()]);

            return;
        }
        $first = ! StaffDevice::query()->where('user_id', $user->id)->exists();
        StaffDevice::create(['user_id' => $user->id, 'fingerprint' => $fingerprint, 'label' => $label, 'ip' => $request->ip(), 'first_seen_at' => now(), 'last_seen_at' => now()]);
        if ($first) {
            return;
        }
        $this->events->record('staff.new_device', $user->isHqAdmin() ? 'alert' : 'info', $request->ip(), $user->email, ['user_id' => $user->id, 'browser' => $label]);
        $this->mail($user, 'New sign-in to your MVA account',
            'Your MVA account was just signed in from a new browser'.($label ? " ({$label})" : '').' at '.now()->timezone('Asia/Kolkata')->format('d M Y, H:i')." IST, from {$request->ip()}.\n\n"
            ."If this was you, there is nothing to do.\nIf it was not you, change your password now and tell HQ: they can sign you out everywhere from HQ → Team.");
    }

    private function mail(User $user, string $subject, string $text): void
    {
        if (! $user->email) {
            return;
        }
        try {
            Mail::raw("Hello {$user->name},\n\n{$text}\n\nMayura Virtual Academy", fn ($m) => $m->to($user->email)->subject($subject));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
