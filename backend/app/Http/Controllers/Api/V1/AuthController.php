<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OtpChallenge;
use App\Models\Student;
use App\Services\Identity\DeviceService;
use App\Services\Identity\OtpService;
use App\Services\Identity\Phone;
use App\Services\Messaging\Messenger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Student sign-in: mobile number → code on WhatsApp (or SMS) → token for this device. */
class AuthController extends Controller
{
    private function device(Request $request): array
    {
        return $request->validate([
            'device' => ['required', 'array'],
            'device.uid' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'device.platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'device.model' => ['nullable', 'string', 'max:80'],
            'device.app_version' => ['nullable', 'string', 'max:20'],
        ])['device'];
    }

    private function phone(Request $request): string
    {
        $phone = Phone::normalise($request->input('phone'));
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a 10-digit Indian mobile number.']);
        }

        return $phone;
    }

    private function challengeJson(OtpChallenge $c, Messenger $messenger): JsonResponse
    {
        return response()->json([
            'challenge_id' => $c->id, 'phone' => Phone::mask($c->phone), 'channel' => $c->channel,
            'expires_in' => max(0, (int) now()->diffInSeconds($c->expires_at, false)), 'resend_in' => OtpService::RESEND_SECONDS,
            'other_channel' => collect($messenger->channels())->first(fn ($ch) => $ch !== $c->channel),
        ]);
    }

    public function requestOtp(Request $request, OtpService $otp, Messenger $messenger): JsonResponse
    {
        $phone = $this->phone($request);
        $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'sms'])]]);
        $device = $this->device($request);

        return $this->challengeJson($otp->request($phone, $request->input('channel'), $device['uid'], $request->ip()), $messenger);
    }

    public function resend(Request $request, OtpChallenge $challenge, OtpService $otp, Messenger $messenger): JsonResponse
    {
        $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'sms'])]]);
        $device = $this->device($request);
        abort_unless($challenge->device_uid === $device['uid'], 404);

        return $this->challengeJson($otp->resend($challenge, $request->input('channel')), $messenger);
    }

    public function verify(Request $request, OtpService $otp, DeviceService $devices): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'switch_device' => ['boolean'],
        ]);
        $device = $this->device($request);
        $challenge = OtpChallenge::query()->whereKey($data['challenge_id'])->where('device_uid', $device['uid'])->first();
        if (! $challenge) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        $otp->verify($challenge, $data['code']);

        $result = DB::transaction(function () use ($challenge, $device, $data, $devices) {
            $student = Student::firstOrCreate(['phone' => $challenge->phone]);
            if ($student->wasRecentlyCreated) {
                AuditLog::record('student.registered', $student, [], 'student', $student->id);
            }
            $signed = $devices->signIn($student, $device, (bool) ($data['switch_device'] ?? false));
            $challenge->update(['consumed_at' => now()]);

            return [$student, $signed];
        });
        [$student, $signed] = $result;

        return response()->json([
            'token' => $signed['token'], 'student' => self::profile($student->fresh()),
            'device' => ['id' => $signed['device']->id, 'kind' => $signed['device']->kind, 'can_download' => $signed['device']->kind === 'phone'],
        ]);
    }

    public function me(Request $request, DeviceService $devices): JsonResponse
    {
        $student = $request->user();
        $device = DeviceService::current($student);

        return response()->json([
            'student' => self::profile($student), 'switches_left' => $devices->switchesLeft($student),
            'device' => $device ? ['id' => $device->id, 'kind' => $device->kind, 'model' => $device->model] : null,
        ]);
    }

    public function logout(Request $request, DeviceService $devices): JsonResponse
    {
        $student = $request->user();
        if ($device = DeviceService::current($student)) {
            $devices->revoke($device, 'signed_out');
        } else {
            $student->currentAccessToken()?->delete();
        }
        AuditLog::record('student.signed_out', $student, [], 'student', $student->id);

        return response()->json(['ok' => true]);
    }

    public static function profile(Student $s): array
    {
        return [
            'id' => $s->id, 'phone' => Phone::mask($s->phone), 'name' => $s->name, 'consent_state' => $s->consent_state,
            'minor' => $s->isMinor(), 'next' => $s->nextStep(),
            'expert' => (bool) $s->expert_reviewer, // Sprint 17A: shows "Looks right" next to "Report a problem"
        ];
    }
}
