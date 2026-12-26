<?php

namespace App\Services\Identity;

use App\Models\AuditLog;
use App\Models\BatchStudent;
use App\Models\LabPin;
use App\Models\Partner;
use App\Models\SharedDevice;
use App\Models\SharedDeviceMember;
use App\Models\Student;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Hash;

/**
 * Sprint 23F: shared tablets and college labs.
 *
 * Family mode: up to 6 students on one tablet. Each joins once with their mobile code and sets a
 * 4-digit PIN; after that they switch with the PIN. The tablet never counts as anyone's own phone,
 * so it never signs a student out of their phone. Lessons downloaded on it are shared (they are
 * encrypted for the tablet, not the student); everything else belongs to the student signed in.
 *
 * Lab mode: a college computer. The student types the college's lab code, their mobile number and
 * the lab PIN they set in their own app. Lab sign-ins last 3 hours at most, never download and
 * never open wellbeing, and the app signs out after 10 quiet minutes.
 */
class SharedDevices
{
    public const MAX_MEMBERS = 6;

    public const LOCK_AFTER = 5;

    public const LOCK_MINUTES = 15;

    public const REMOVE_AFTER = 10;

    public const LAB_HOURS = 3;

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private function fail(string $key, int $status, string $code, array $params = []): never
    {
        throw new HttpResponseException(response()->json(['message' => __("shared.$key", $params), 'code' => $code], $status));
    }

    private function checkPin(string $pin): void
    {
        if (! preg_match('/^\d{4}$/', $pin)) {
            $this->fail('pin_format', 422, 'pin_format');
        }
        if (in_array($pin, ['0000', '1111', '1234', '4321', '2222', '9999', '1212'], true)) {
            $this->fail('pin_easy', 422, 'pin_easy');
        }
    }

    public static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        if (! $parts || $parts[0] === '') {
            return __('shared.student');
        }

        return $parts[0].(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : '');
    }

    /** @return array{token: string, member: SharedDeviceMember} */
    public function join(Student $student, array $device, string $pin): array
    {
        $this->checkPin($pin);
        $row = SharedDevice::firstOrCreate(['device_uid' => $device['uid'], 'kind' => 'family'], ['platform' => $device['platform'], 'model' => $device['model'] ?? null]);
        $member = $row->members()->where('student_id', $student->id)->first();
        if (! $member && $row->members()->count() >= self::MAX_MEMBERS) {
            $this->fail('full', 409, 'shared_full', ['max' => self::MAX_MEMBERS]);
        }
        $member ??= new SharedDeviceMember(['shared_device_id' => $row->id, 'student_id' => $student->id]);
        $member->fill(['pin_hash' => Hash::make($pin), 'failed' => 0, 'locked_until' => null, 'last_used_at' => now()])->save();
        $row->update(['last_seen_at' => now(), 'model' => $device['model'] ?? $row->model]);
        AuditLog::record('shared.joined', $student, ['device' => $row->id], 'student', $student->id);

        return ['token' => $this->issue($student, "shared:{$member->id}", ['study', 'download'], now()->addDays(30)), 'member' => $member];
    }

    /** Who can switch in on this tablet: short names only. */
    public function members(string $uid): array
    {
        $row = SharedDevice::query()->where('device_uid', $uid)->where('kind', 'family')->first();
        if (! $row) {
            return [];
        }

        return $row->members()->with('student')->orderByDesc('last_used_at')->get()->map(fn (SharedDeviceMember $m) => [
            'id' => $m->id, 'name' => self::shortName($m->student?->name),
            'locked' => $m->locked_until?->isFuture() ?? false,
        ])->values()->all();
    }

    /** @return array{token: string, student: Student} */
    public function switchTo(string $uid, int $memberId, string $pin): array
    {
        $member = SharedDeviceMember::query()->with(['device', 'student'])->whereKey($memberId)->first();
        if (! $member || $member->device?->device_uid !== $uid || $member->device->kind !== 'family' || ! $member->student) {
            $this->fail('not_here', 404, 'shared_missing');
        }
        if ($member->locked_until?->isFuture()) {
            $this->fail('locked', 423, 'pin_locked', ['minutes' => max(1, (int) ceil(now()->diffInMinutes($member->locked_until)))]);
        }
        if ($member->student->status === 'suspended') {
            $this->fail('paused', 403, 'suspended');
        }
        if (! Hash::check($pin, $member->pin_hash)) {
            $failed = $member->failed + 1;
            if ($failed >= self::REMOVE_AFTER) {
                AuditLog::record('shared.removed_after_pins', $member->student, ['device' => $member->shared_device_id], 'system', null);
                $this->dropTokens($member->student, "shared:{$member->id}");
                $member->delete();
                $this->fail('removed', 410, 'shared_removed');
            }
            $member->update(['failed' => $failed, 'locked_until' => $failed % self::LOCK_AFTER === 0 ? now()->addMinutes(self::LOCK_MINUTES) : null]);
            $this->fail('wrong_pin', 422, 'pin_wrong', ['left' => self::LOCK_AFTER - ($failed % self::LOCK_AFTER)]);
        }
        $member->update(['failed' => 0, 'locked_until' => null, 'last_used_at' => now()]);
        $member->device->update(['last_seen_at' => now()]);

        return ['token' => $this->issue($member->student, "shared:{$member->id}", ['study', 'download'], now()->addDays(30)), 'student' => $member->student];
    }

    /** The student takes themselves off this tablet (their PIN and sign-in there end). */
    public function leave(Student $student): bool
    {
        $name = $student->currentAccessToken()?->name ?? '';
        if (! str_starts_with($name, 'shared:')) {
            return false;
        }
        $member = SharedDeviceMember::query()->whereKey((int) substr($name, 7))->where('student_id', $student->id)->first();
        $this->dropTokens($student, $name);
        $member?->delete();
        AuditLog::record('shared.left', $student, [], 'student', $student->id);

        return true;
    }

    // ---- College labs ----

    public function labCode(Partner $college, bool $fresh = false): string
    {
        if (! $college->lab_code || $fresh) {
            do {
                $c = 'LAB-';
                for ($i = 0; $i < 6; $i++) {
                    $c .= ($i === 3 ? '-' : '').self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
                }
            } while (Partner::query()->where('lab_code', $c)->exists());
            $college->update(['lab_code' => $c]);
        }

        return $college->lab_code;
    }

    private function college(string $code): ?Partner
    {
        $code = strtoupper(trim($code));

        return $code === '' ? null : Partner::query()->where('lab_code', $code)->where('kind', 'school')->where('active', true)->first();
    }

    public function checkLab(string $code): ?array
    {
        $p = $this->college($code);

        return $p ? ['college' => $p->name] : null;
    }

    /** Colleges where the student is in an active batch. */
    public function studentColleges(Student $student): array
    {
        return BatchStudent::query()->where('batch_students.student_id', $student->id)->where('batch_students.status', 'active')
            ->join('batches', 'batches.id', '=', 'batch_students.batch_id')
            ->join('partners', 'partners.id', '=', 'batches.partner_id')->where('partners.kind', 'school')->where('partners.active', true)
            ->distinct()->pluck('partners.name', 'partners.id')->all();
    }

    public function labState(Student $student): array
    {
        $colleges = $this->studentColleges($student);
        $set = LabPin::query()->where('student_id', $student->id)->whereIn('partner_id', array_keys($colleges))->pluck('partner_id')->all();

        return ['colleges' => collect($colleges)->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'pin_set' => in_array($id, $set)])->values()->all()];
    }

    public function setLabPin(Student $student, int $partnerId, string $pin): array
    {
        $this->checkPin($pin);
        if (! array_key_exists($partnerId, $this->studentColleges($student))) {
            $this->fail('no_college', 403, 'lab_not_member');
        }
        LabPin::updateOrCreate(['student_id' => $student->id, 'partner_id' => $partnerId], ['pin_hash' => Hash::make($pin), 'failed' => 0, 'locked_until' => null]);
        AuditLog::record('lab.pin_set', $student, ['partner' => $partnerId], 'student', $student->id);

        return $this->labState($student);
    }

    /** @return array{token: string, student: Student, college: string} */
    public function labSignIn(string $code, string $phone, string $pin, array $device): array
    {
        $college = $this->college($code);
        if (! $college) {
            $this->fail('lab_code', 422, 'lab_code');
        }
        $student = Student::query()->where('phone', $phone)->first();
        $lab = $student ? LabPin::query()->where('student_id', $student->id)->where('partner_id', $college->id)->first() : null;
        if (! $student || ! $lab || ! array_key_exists($college->id, $this->studentColleges($student))) {
            $this->fail('lab_unknown', 422, 'lab_unknown');
        }
        if ($lab->locked_until?->isFuture()) {
            $this->fail('locked', 423, 'pin_locked', ['minutes' => max(1, (int) ceil(now()->diffInMinutes($lab->locked_until)))]);
        }
        if ($student->status === 'suspended') {
            $this->fail('paused', 403, 'suspended');
        }
        if (! Hash::check($pin, $lab->pin_hash)) {
            $failed = $lab->failed + 1;
            $lab->update(['failed' => $failed, 'locked_until' => $failed % self::LOCK_AFTER === 0 ? now()->addMinutes(self::LOCK_MINUTES) : null]);
            $this->fail('lab_unknown', 422, 'lab_unknown');
        }
        $lab->update(['failed' => 0, 'locked_until' => null]);
        $row = SharedDevice::firstOrCreate(['device_uid' => $device['uid'], 'kind' => 'lab'], ['platform' => $device['platform'], 'model' => $device['model'] ?? null, 'partner_id' => $college->id]);
        $row->update(['last_seen_at' => now(), 'partner_id' => $college->id]);
        // One lab seat at a time: a new lab sign-in ends the student's earlier one.
        $student->tokens()->where('name', 'like', 'lab:%')->delete();
        $token = $this->issue($student, "lab:{$row->id}", ['study'], now()->addHours(self::LAB_HOURS));
        AuditLog::record('lab.signed_in', $student, ['partner' => $college->id, 'device' => $row->id], 'student', $student->id);

        return ['token' => $token, 'student' => $student, 'college' => $college->name];
    }

    /** For the college: lab computers in use and sign-ins this week. */
    public function labSummary(Partner $college): array
    {
        $devices = SharedDevice::query()->where('kind', 'lab')->where('partner_id', $college->id)->get();

        return [
            'code' => $college->lab_code,
            'computers' => $devices->count(),
            'week' => AuditLog::query()->where('action', 'lab.signed_in')->where('created_at', '>=', now()->subDays(7)->utc())
                ->where('meta->partner', $college->id)->count(),
        ];
    }

    public static function mode(Student $student): string
    {
        $name = $student->currentAccessToken()?->name ?? '';

        return str_starts_with($name, 'lab:') ? 'lab' : (str_starts_with($name, 'shared:') ? 'family' : 'own');
    }

    private function issue(Student $student, string $name, array $abilities, $expires): string
    {
        $this->dropTokens($student, $name);

        return $student->createToken($name, $abilities, $expires)->plainTextToken;
    }

    private function dropTokens(Student $student, string $name): void
    {
        $student->tokens()->where('name', $name)->delete();
    }
}
