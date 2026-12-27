<?php

namespace App\Services\Security;

use App\Models\AppSetting;
use App\Models\OtpChallenge;
use App\Models\Student;
use App\Services\Identity\OtpService;
use App\Services\Identity\Phone;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 26A: stops OTP pumping (bots asking for codes to many numbers to run up SMS bills) before a
 * code is sent. Works alongside the per-number limits in OtpService:
 *  1. per network (IP) per hour and per day, generous because a college lab shares one address;
 *  2. a nationwide daily ceiling: at 80% HQ is alerted; above it only numbers already registered get codes;
 *  3. a human check on the web (Turnstile) and a genuine-app check on Android (Play Integrity) when set up.
 * If a check provider cannot be reached the request goes ahead (students are never locked out by an
 * outage) and the limits above still apply.
 */
class SignInGuard
{
    public const DEFAULTS = ['ip_hour' => 60, 'ip_day' => 300, 'national_day' => 20000, 'ios_unattested' => true];

    public function __construct(private readonly SecurityEvents $events, private readonly BotCheck $bots) {}

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, (array) AppSetting::get('security.sign_in', []));
    }

    /** Before a new code is sent. */
    public function beforeCode(Request $request, string $phone, array $device): void
    {
        $ip = (string) $request->ip();
        $masked = Phone::mask($phone);
        $this->networkLimits($ip, $masked);
        $this->nationalLimit($ip, $phone, $masked);
        $this->proof($request, $ip, $phone, $device, $masked);
    }

    /** Before a resend: the same network limits (the human check was passed for this code already). */
    public function beforeResend(Request $request, string $phone): void
    {
        $this->networkLimits((string) $request->ip(), Phone::mask($phone));
    }

    private function networkLimits(string $ip, string $masked): void
    {
        $s = self::settings();
        $hour = (int) OtpChallenge::query()->where('ip', $ip)->where('created_at', '>=', now()->subHour())->sum('sends');
        $day = (int) OtpChallenge::query()->where('ip', $ip)->where('created_at', '>=', now()->subDay())->sum('sends');
        if ($hour >= $s['ip_hour'] || $day >= $s['ip_day']) {
            $this->events->record('otp.ip_limit', $this->events->count('otp.ip_limit', now()->subHour(), $ip) >= 5 ? 'alert' : 'warn', $ip, $masked, ['hour' => $hour, 'day' => $day]);
            throw ValidationException::withMessages(['phone' => 'Too many sign-in codes from this network. Please try again in an hour.']);
        }
    }

    private function nationalLimit(string $ip, string $phone, string $masked): void
    {
        $cap = (int) self::settings()['national_day'];
        $today = (int) OtpChallenge::query()->where('created_at', '>=', now()->subDay())->sum('sends');
        if ($today >= (int) floor($cap * 0.8) && $today < $cap) {
            $this->events->record('otp.national_soft', 'alert', null, null, ['last_24h' => $today, 'cap' => $cap]);
        }
        if ($today >= $cap && ! Student::query()->where('phone', $phone)->exists()) {
            $this->events->record('otp.national_hard', 'alert', $ip, $masked, ['last_24h' => $today, 'cap' => $cap]);
            throw new HttpResponseException(response()->json([
                'message' => 'New sign-ups are paused for a short while. Please try again in a few hours.', 'code' => 'signups_paused',
            ], 503));
        }
    }

    private function proof(Request $request, string $ip, string $phone, array $device, string $masked): void
    {
        if (OtpService::isReviewPhone($phone)) {
            return; // the store reviewers' number never gets a code sent
        }
        $platform = $device['platform'] ?? 'web';
        if ($platform === 'web') {
            $result = $this->bots->web($request->input('bot_token'), $ip);
            $type = 'otp.bot_failed';
            $message = 'Please complete the check that you are a person, then try again.';
        } elseif ($platform === 'android') {
            $result = $this->bots->app($request->header('X-Integrity-Token'), $phone, (string) $device['uid']);
            $type = 'otp.integrity_failed';
            $message = 'Please install MVA from Google Play to sign in.';
        } else {
            // iPhone: App Attest arrives with the iOS release; until then HQ can refuse unattested iPhones.
            if (! self::settings()['ios_unattested'] && $this->bots->integrityOn()) {
                $this->events->record('otp.integrity_failed', 'warn', $ip, $masked, ['platform' => 'ios']);
                throw ValidationException::withMessages(['phone' => 'Please update MVA from the App Store to sign in.']);
            }

            return;
        }
        if ($result === 'failed') {
            $this->events->record($type, $this->events->count($type, now()->subHour()) >= 20 ? 'alert' : 'warn', $ip, $masked, ['platform' => $platform]);
            throw ValidationException::withMessages(['phone' => $message]);
        }
        if ($result === 'unavailable') {
            $this->events->record('otp.check_unavailable', $this->events->count('otp.check_unavailable', now()->subHour()) >= 10 ? 'alert' : 'warn', $ip, null, ['platform' => $platform]);
        }
    }
}
