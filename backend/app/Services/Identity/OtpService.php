<?php

namespace App\Services\Identity;

use App\Models\OtpChallenge;
use App\Services\Messaging\Messenger;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sign-in codes: 6 digits, valid 5 minutes, 5 tries. WhatsApp first; SMS after 30 seconds.
 * Limits stop code flooding: 3 sends per code, 5 per number per hour, 10 per day.
 */
class OtpService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 30;

    public const MAX_SENDS_PER_CHALLENGE = 3;

    public const MAX_PER_HOUR = 5;

    public const MAX_PER_DAY = 10;

    public function __construct(private readonly Messenger $messenger) {}

    public function request(string $phone, ?string $channel, ?string $deviceUid, ?string $ip): OtpChallenge
    {
        $this->checkVolume($phone);
        $channel = $this->pickChannel($channel);
        OtpChallenge::query()->where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        $code = $this->newCode($phone);
        $challenge = OtpChallenge::create([
            'phone' => $phone, 'purpose' => 'login', 'code_hash' => $this->hash($phone, $code), 'channel' => $channel,
            'device_uid' => $deviceUid, 'ip' => $ip, 'last_sent_at' => now(), 'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->send($challenge, $code);

        return $challenge;
    }

    /** A new code on the same or the other channel (the old code stops working). */
    public function resend(OtpChallenge $challenge, ?string $channel): OtpChallenge
    {
        if (! $challenge->isOpen()) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        $wait = self::RESEND_SECONDS - (int) $challenge->last_sent_at->diffInSeconds(now());
        if ($wait > 0) {
            throw ValidationException::withMessages(['code' => "Please wait {$wait} seconds before asking again."]);
        }
        if ($challenge->sends >= self::MAX_SENDS_PER_CHALLENGE) {
            throw ValidationException::withMessages(['code' => 'Too many codes sent. Start again in a few minutes.']);
        }
        $this->checkVolume($challenge->phone);
        $code = $this->newCode($challenge->phone);
        $challenge->update([
            'channel' => $this->pickChannel($channel ?? $challenge->channel), 'code_hash' => $this->hash($challenge->phone, $code),
            'sends' => $challenge->sends + 1, 'attempts' => 0, 'last_sent_at' => now(), 'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->send($challenge, $code);

        return $challenge;
    }

    /** Checks the code; the challenge stays usable until consumed (a device switch may need a second call). */
    public function verify(OtpChallenge $challenge, string $code): void
    {
        if (! $challenge->isOpen()) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        if ($challenge->verified_at) {
            return;
        }
        if ($challenge->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'Too many wrong tries. Ask for a new code.']);
        }
        if (! hash_equals($challenge->code_hash, $this->hash($challenge->phone, $code))) {
            $challenge->increment('attempts');
            $left = self::MAX_ATTEMPTS - $challenge->attempts;
            throw ValidationException::withMessages(['code' => $left > 0 ? "That code is not right. {$left} tries left." : 'Too many wrong tries. Ask for a new code.']);
        }
        $challenge->update(['verified_at' => now()]);
    }

    private function checkVolume(string $phone): void
    {
        $hour = (int) OtpChallenge::query()->where('phone', $phone)->where('created_at', '>=', now()->subHour())->sum('sends');
        $day = (int) OtpChallenge::query()->where('phone', $phone)->where('created_at', '>=', now()->subDay())->sum('sends');
        if ($hour >= self::MAX_PER_HOUR || $day >= self::MAX_PER_DAY) {
            throw ValidationException::withMessages(['phone' => 'Too many codes for this number. Please try again later.']);
        }
    }

    private function pickChannel(?string $wanted): string
    {
        $available = $this->messenger->channels();
        if (! $available) {
            throw new HttpResponseException(response()->json(['message' => 'Sign-in is not available right now. Please try again later.'], 503));
        }

        return in_array($wanted, $available, true) ? $wanted : $available[0];
    }

    private function send(OtpChallenge $challenge, string $code): void
    {
        if (self::isReviewPhone($challenge->phone)) {
            return; // the store reviewers' account: no message is sent; its code is in the store notes
        }
        try {
            $this->messenger->sendOtp($challenge->phone, $code, $challenge->channel);
        } catch (Throwable $e) {
            report($e);
            $other = $challenge->channel === 'whatsapp' ? 'sms' : 'whatsapp';
            if ($this->messenger->available($other)) {
                $challenge->update(['channel' => $other]);
                $this->messenger->sendOtp($challenge->phone, $code, $other);

                return;
            }
            throw new HttpResponseException(response()->json(['message' => 'We could not send the code. Please try again.'], 503));
        }
    }

    private function newCode(?string $phone = null): string
    {
        if ($phone !== null && self::isReviewPhone($phone)) {
            return (string) config('mva.store_review.code');
        }

        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Sprint 8E: Google Play and Apple reviewers cannot receive our WhatsApp or SMS codes, so one
     * dedicated number (never a real person's) can sign in with a fixed code — only while
     * STORE_REVIEW_PHONE and a 6-digit STORE_REVIEW_CODE are set on the server. Off by default.
     */
    public static function isReviewPhone(string $phone): bool
    {
        $review = (string) config('mva.store_review.phone');

        return $review !== '' && preg_match('/^\d{6}$/', (string) config('mva.store_review.code')) === 1 && hash_equals(Phone::normalise($review) ?? '', $phone);
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, (string) config('app.key'));
    }
}
