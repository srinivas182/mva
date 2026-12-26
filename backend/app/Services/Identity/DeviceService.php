<?php

namespace App\Services\Identity;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentDevice;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One active phone per student, plus one web browser for study (no downloads on web).
 * Moving to a new phone is self-service up to the student's allowance (2) in 30 days;
 * after that HQ unlocks it. Signing in on a new phone signs the old one out.
 */
class DeviceService
{
    public const WINDOW_DAYS = 30;

    public const TOKEN_DAYS = 180;

    /** @return array{device: StudentDevice, token: string} */
    public function signIn(Student $student, array $device, bool $switch): array
    {
        return DB::transaction(function () use ($student, $device, $switch) {
            $kind = $device['platform'] === 'web' ? 'web' : 'phone';
            $current = $student->devices()->where('kind', $kind)->whereNull('revoked_at')->latest('id')->first();

            if ($current && $current->device_uid !== $device['uid']) {
                if ($kind === 'web') {
                    $this->revoke($current, 'replaced');
                } else {
                    $left = $this->switchesLeft($student);
                    if ($left <= 0) {
                        throw new HttpResponseException(response()->json([
                            'message' => 'You have changed phones too often this month. Ask MVA support to unlock your new phone.',
                            'code' => 'device_locked', 'current_device' => $current->model,
                        ], 423));
                    }
                    if (! $switch) {
                        throw new HttpResponseException(response()->json([
                            'message' => 'Your account is active on another phone'.($current->model ? " ({$current->model})" : '').'. Move it to this phone?',
                            'code' => 'device_switch_needed', 'current_device' => $current->model, 'switches_left' => $left,
                        ], 409));
                    }
                    $this->revoke($current, 'switched');
                    AuditLog::record('device.switched', $student, ['from' => $current->model, 'to' => $device['model'] ?? null, 'left' => $left - 1], 'student', $student->id);
                }
                $current = null;
            }

            $row = $current ?? StudentDevice::create([
                'student_id' => $student->id, 'device_uid' => $device['uid'], 'platform' => $device['platform'], 'kind' => $kind, 'bound_at' => now(),
            ]);
            $row->fill(['model' => $device['model'] ?? $row->model, 'app_version' => $device['app_version'] ?? $row->app_version, 'last_seen_at' => now()])->save();
            $abilities = $kind === 'phone' ? ['study', 'download'] : ['study'];
            // Sprint 25B (security audit): device sign-ins last 180 days; then the student signs in again with a code.
            $token = $student->createToken("device:{$row->id}", $abilities, now()->addDays(self::TOKEN_DAYS))->plainTextToken;
            AuditLog::record('student.signed_in', $student, ['device' => $row->id, 'platform' => $row->platform], 'student', $student->id);

            return ['device' => $row, 'token' => $token];
        });
    }

    public function switchesLeft(Student $student): int
    {
        $used = $student->devices()->where('kind', 'phone')->where('revoked_reason', 'switched')
            ->where('revoked_at', '>=', now()->subDays(self::WINDOW_DAYS))->count();

        return max(0, $student->device_switch_allowance - $used);
    }

    public function revoke(StudentDevice $device, string $reason): void
    {
        $device->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
        PersonalAccessToken::query()->where('tokenable_type', $device->student->getMorphClass())
            ->where('tokenable_id', $device->student_id)->where('name', "device:{$device->id}")->delete();
    }

    /** HQ: frees the student to sign in on a new phone without using a switch. */
    public function unlockNewPhone(Student $student, int $byUserId): void
    {
        $student->devices()->where('kind', 'phone')->whereNull('revoked_at')->get()->each(fn ($d) => $this->revoke($d, 'hq_reset'));
        AuditLog::record('device.hq_unlocked', $student, [], 'user', $byUserId);
    }

    public function signOutEverywhere(Student $student, string $actorType, ?int $actorId): void
    {
        $student->devices()->whereNull('revoked_at')->get()->each(fn ($d) => $this->revoke($d, 'signed_out'));
        $student->tokens()->delete();
        AuditLog::record('student.signed_out_everywhere', $student, [], $actorType, $actorId);
    }

    /** The device behind the current token, if any. */
    public static function current(Student $student): ?StudentDevice
    {
        $name = $student->currentAccessToken()?->name ?? '';

        return str_starts_with($name, 'device:') ? StudentDevice::find((int) substr($name, 7)) : null;
    }
}
