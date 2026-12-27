<?php

namespace App\Services\Security;

use App\Enums\PortalRole;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sprint 26A: records security events and tells HQ about the serious ones.
 * Alerts go by email to every HQ admin, at most once an hour per kind, and show on HQ → Security
 * and HQ → System health. Events never hold codes, passwords or full phone numbers.
 */
class SecurityEvents
{
    public const TITLES = [
        'otp.ip_limit' => 'Too many sign-in codes from one network',
        'otp.national_soft' => 'Sign-in codes nearing the daily limit',
        'otp.national_hard' => 'Daily sign-in code limit reached: new numbers paused',
        'otp.bot_failed' => 'Sign-in code refused: human check failed',
        'otp.integrity_failed' => 'Sign-in code refused: not the genuine MVA app',
        'otp.check_unavailable' => 'Human or app check could not be reached',
        'staff.locked' => 'Staff account locked after failed sign-ins',
        'staff.new_device' => 'Staff sign-in from a new device',
        'form.bot_failed' => 'Website form refused: human check failed',
        'upload.infected' => 'Infected upload refused',
        'upload.scanner_down' => 'Upload scanner not answering',
        'payout.bank_changed' => 'Partner payout details changed: payouts held 48 hours',
        'ai.blocked' => 'Ask Mayura message blocked',
        'backup.offsite_failed' => 'Off-site backup copy failed',
        'ai.spend_cap' => 'Student reached the daily AI limit',
    ];

    /** Events that mean a request was refused (for "Requests blocked" on HQ → Security). */
    public const BLOCKS = ['otp.ip_limit', 'otp.national_hard', 'otp.bot_failed', 'otp.integrity_failed', 'staff.locked', 'form.bot_failed', 'upload.infected', 'ai.blocked'];

    public function record(string $type, string $severity = 'info', ?string $ip = null, ?string $subject = null, array $detail = []): SecurityEvent
    {
        $event = SecurityEvent::create(['type' => $type, 'severity' => $severity, 'ip' => $ip, 'subject' => $subject, 'detail' => $detail ?: null]);
        if ($severity === 'alert') {
            $this->alertHq($event);
        }

        return $event;
    }

    /** Count of events of a type since a time (for limits and the health check). */
    public function count(string $type, \DateTimeInterface $since, ?string $ip = null): int
    {
        return SecurityEvent::query()->where('type', $type)->where('created_at', '>=', $since)
            ->when($ip, fn ($q) => $q->where('ip', $ip))->count();
    }

    private function alertHq(SecurityEvent $event): void
    {
        if (! Cache::add('security.alerted.'.$event->type, 1, now()->addHour())) {
            return;
        }
        $title = self::TITLES[$event->type] ?? $event->type;
        $body = "{$title}.\n\n"
            .($event->subject ? "About: {$event->subject}\n" : '')
            .($event->ip ? "From: {$event->ip}\n" : '')
            .'When: '.$event->created_at?->timezone('Asia/Kolkata')->format('d M Y, H:i')." IST\n\n"
            .'See HQ → Security for details and settings: '.url('/hq/security')."\n\n"
            ."You get at most one email an hour for each kind of alert.\n\nMayura Virtual Academy";
        foreach (User::query()->where('role', PortalRole::HqAdmin)->whereNotNull('email')->pluck('email') as $email) {
            try {
                Mail::raw($body, fn ($m) => $m->to($email)->subject('MVA security alert: '.$title));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
