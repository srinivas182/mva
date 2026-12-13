<?php

namespace App\Services\Identity;

use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\Student;
use App\Services\Messaging\Messenger;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Consent before any learning data is processed. Students 18 and over consent themselves.
 * Under 18, a parent or guardian confirms from a link sent to their own WhatsApp (or SMS):
 * possession of the parent's phone is the verification. Either can withdraw at any time,
 * which pauses the account and signs it out everywhere.
 */
class ConsentService
{
    public const LINK_DAYS = 7;

    public const MAX_SENDS = 3;

    public function __construct(private readonly Messenger $messenger, private readonly DeviceService $devices) {}

    public function studentConsent(Student $student, array $data): Student
    {
        return DB::transaction(function () use ($student, $data) {
            $student->fill(['name' => $data['name'], 'birth_year' => $data['birth_year'], 'birth_month' => $data['birth_month']])->save();
            Consent::create([
                'student_id' => $student->id, 'given_by' => 'student', 'notice_version' => PrivacyNotice::VERSION,
                'purposes' => array_keys(PrivacyNotice::PURPOSES), 'status' => 'granted', 'method' => 'in_app', 'granted_at' => now(),
                'evidence' => ['ip' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 200)],
            ]);
            $parent = $student->consents()->where('given_by', 'parent')->where('status', 'granted')->where('notice_version', PrivacyNotice::VERSION)->exists();
            $student->update(['consent_state' => $student->isMinor() && ! $parent ? 'parent_pending' : 'granted', 'status' => 'active']);
            AuditLog::record('consent.student_granted', $student, ['notice' => PrivacyNotice::VERSION, 'minor' => $student->isMinor()], 'student', $student->id);

            return $student;
        });
    }

    /** Sends (or re-sends) the consent link to the parent. */
    public function requestParent(Student $student, string $parentPhone, string $relation, ?string $channel): Consent
    {
        if ($student->consent_state !== 'parent_pending') {
            throw ValidationException::withMessages(['parent_phone' => 'Parent consent is not needed now.']);
        }
        if ($parentPhone === $student->phone) {
            throw ValidationException::withMessages(['parent_phone' => 'Enter your parent\'s or guardian\'s number, not your own.']);
        }
        $consent = $student->consents()->where('given_by', 'parent')->where('status', 'pending')->latest('id')->first();
        if ($consent && $consent->parent_phone === $parentPhone && $consent->sends >= self::MAX_SENDS) {
            throw ValidationException::withMessages(['parent_phone' => 'The link was already sent 3 times. Ask your parent to check WhatsApp and SMS, or try another number tomorrow.']);
        }
        if ($consent && $consent->parent_phone !== $parentPhone) {
            $consent->update(['status' => 'expired']);
            $consent = null;
        }
        $available = $this->messenger->channels();
        if (! $available) {
            throw new HttpResponseException(response()->json(['message' => 'Messages cannot be sent right now. Please try again later.'], 503));
        }
        $channel = in_array($channel, $available, true) ? $channel : $available[0];
        $token = Str::random(40);
        $consent ??= new Consent(['student_id' => $student->id, 'given_by' => 'parent', 'parent_phone' => $parentPhone, 'status' => 'pending', 'sends' => 0]);
        $consent->fill([
            'relation' => $relation, 'notice_version' => PrivacyNotice::VERSION, 'purposes' => array_keys(PrivacyNotice::PURPOSES),
            'method' => $channel === 'whatsapp' ? 'whatsapp_link' : 'sms_link', 'token_hash' => hash('sha256', $token),
            'sends' => $consent->sends + 1, 'expires_at' => now()->addDays(self::LINK_DAYS),
        ])->save();
        try {
            $this->messenger->sendConsentLink($parentPhone, $student->name ?: 'Your child', url("/parent-consent/{$token}"), $token, $channel);
        } catch (Throwable $e) {
            report($e);
            throw new HttpResponseException(response()->json(['message' => 'We could not send the message. Check the number and try again.'], 503));
        }
        AuditLog::record('consent.parent_requested', $student, ['parent' => Phone::mask($parentPhone), 'channel' => $channel], 'student', $student->id);

        return $consent;
    }

    public function findByToken(string $token): ?Consent
    {
        return Consent::query()->where('token_hash', hash('sha256', $token))->where('given_by', 'parent')->with('student')->first();
    }

    public function parentDecision(Consent $consent, bool $agree, string $parentName): Consent
    {
        if ($consent->status !== 'pending' || $consent->expires_at?->isPast()) {
            throw ValidationException::withMessages(['decision' => 'This link is no longer active. Ask your child to send a new one from the app.']);
        }
        $evidence = ['ip' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 200), 'at' => now()->toIso8601String()];

        return DB::transaction(function () use ($consent, $agree, $parentName, $evidence) {
            $consent->update([
                'status' => $agree ? 'granted' : 'declined', 'parent_name' => $parentName, 'granted_at' => $agree ? now() : null, 'evidence' => $evidence,
            ]);
            if ($agree) {
                $consent->student->update(['consent_state' => 'granted', 'status' => 'active']);
            }
            AuditLog::record($agree ? 'consent.parent_granted' : 'consent.parent_declined', $consent->student, ['notice' => $consent->notice_version], 'parent', $consent->id);

            return $consent;
        });
    }

    /** Withdrawal by the student (in the app), the parent (from the link) or HQ (on request). */
    public function withdraw(Student $student, string $by, ?int $actorId = null): void
    {
        DB::transaction(function () use ($student, $by, $actorId) {
            $student->consents()->whereIn('status', ['granted', 'pending'])->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
            $student->update(['consent_state' => 'withdrawn', 'status' => 'consent_withdrawn']);
            $this->devices->signOutEverywhere($student, $by, $actorId);
            AuditLog::record('consent.withdrawn', $student, ['by' => $by], $by, $actorId);
        });
    }
}
