<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OtpChallenge;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Identity\DeviceService;
use App\Services\Identity\OtpService;
use App\Services\Identity\Phone;
use App\Services\Identity\SharedDevices;
use App\Services\Languages\Languages;
use App\Services\Messaging\Messenger;
use App\Services\Security\BotCheck;
use App\Services\Security\SignInGuard;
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

    /** Sprint 26A: the public keys the sign-in screen needs for the human or app check. */
    public function securityConfig(BotCheck $bots): JsonResponse
    {
        return response()->json($bots->publicConfig());
    }

    public function requestOtp(Request $request, OtpService $otp, Messenger $messenger, SignInGuard $guard): JsonResponse
    {
        $phone = $this->phone($request);
        $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'sms'])], 'bot_token' => ['nullable', 'string', 'max:2048']]);
        $device = $this->device($request);
        $guard->beforeCode($request, $phone, $device); // Sprint 26A: OTP pumping

        return $this->challengeJson($otp->request($phone, $request->input('channel'), $device['uid'], $request->ip()), $messenger);
    }

    public function resend(Request $request, OtpChallenge $challenge, OtpService $otp, Messenger $messenger, SignInGuard $guard): JsonResponse
    {
        $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'sms'])]]);
        $device = $this->device($request);
        abort_unless($challenge->device_uid === $device['uid'], 404);
        $guard->beforeResend($request, $challenge->phone);

        return $this->challengeJson($otp->resend($challenge, $request->input('channel')), $messenger);
    }

    public function verify(Request $request, OtpService $otp, DeviceService $devices): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'switch_device' => ['boolean'],
            'shared' => ['boolean'], // Sprint 23F: joining a shared tablet (needs a 4-digit PIN)
            'pin' => ['required_if:shared,true', 'nullable', 'string'],
        ]);
        $device = $this->device($request);
        $challenge = OtpChallenge::query()->whereKey($data['challenge_id'])->where('device_uid', $device['uid'])->first();
        if (! $challenge) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        $otp->verify($challenge, $data['code']);

        if ($data['shared'] ?? false) {
            [$student, $joined] = DB::transaction(function () use ($challenge, $device, $data) {
                $student = Student::firstOrCreate(['phone' => $challenge->phone]);
                if ($student->wasRecentlyCreated) {
                    AuditLog::record('student.registered', $student, [], 'student', $student->id);
                }
                $joined = app(SharedDevices::class)->join($student, $device, (string) $data['pin']);
                $challenge->update(['consumed_at' => now()]);

                return [$student, $joined];
            });

            return response()->json([
                'token' => $joined['token'], 'student' => self::profile($student->fresh()),
                'device' => ['id' => null, 'kind' => 'shared', 'can_download' => true], 'mode' => 'family',
            ]);
        }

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
            'student' => self::profile($student), 'switches_left' => $devices->switchesLeft($student), 'mode' => SharedDevices::mode($student),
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

    /** Sprint 24A: the student's language, for tips and messages sent while the app is closed. */
    public function language(Request $request): JsonResponse
    {
        $data = $request->validate(['language' => ['required', 'string', 'max:8']]);
        abort_unless(Languages::supports($data['language']), 422, 'That language is not available yet.');
        $student = $request->user()->load('profile');
        $student->profile?->update(['language' => $data['language']]);

        return response()->json(['language' => $data['language']]);
    }

    // ---- Sprint 23F: shared tablets and college labs ----

    public function sharedMembers(Request $request, SharedDevices $shared): JsonResponse
    {
        return response()->json(['members' => $shared->members($this->device($request)['uid'])]);
    }

    public function sharedSwitch(Request $request, SharedDevices $shared): JsonResponse
    {
        $data = $request->validate(['member_id' => ['required', 'integer'], 'pin' => ['required', 'string', 'max:8']]);
        $r = $shared->switchTo($this->device($request)['uid'], (int) $data['member_id'], $data['pin']);

        return response()->json(['token' => $r['token'], 'student' => self::profile($r['student']), 'mode' => 'family']);
    }

    public function sharedLeave(Request $request, SharedDevices $shared): JsonResponse
    {
        return response()->json(['ok' => $shared->leave($request->user())]);
    }

    public function labCheck(Request $request, SharedDevices $shared): JsonResponse
    {
        $request->validate(['lab_code' => ['required', 'string', 'max:16']]);
        $r = $shared->checkLab($request->input('lab_code'));
        if (! $r) {
            throw ValidationException::withMessages(['lab_code' => __('shared.lab_code')]);
        }

        return response()->json($r);
    }

    public function labSignIn(Request $request, SharedDevices $shared): JsonResponse
    {
        $data = $request->validate(['lab_code' => ['required', 'string', 'max:16'], 'pin' => ['required', 'string', 'max:8']]);
        $r = $shared->labSignIn($data['lab_code'], $this->phone($request), $data['pin'], $this->device($request));

        return response()->json(['token' => $r['token'], 'student' => self::profile($r['student']), 'mode' => 'lab', 'college' => $r['college'], 'expires_in' => SharedDevices::LAB_HOURS * 3600]);
    }

    public function labState(Request $request, SharedDevices $shared): JsonResponse
    {
        return response()->json($shared->labState($request->user()));
    }

    public function labPin(Request $request, SharedDevices $shared): JsonResponse
    {
        $data = $request->validate(['partner_id' => ['required', 'integer'], 'pin' => ['required', 'string', 'max:8']]);
        abort_if(SharedDevices::mode($request->user()) === 'lab', 403, __('shared.own_phone'));

        return response()->json($shared->setLabPin($request->user(), (int) $data['partner_id'], $data['pin']));
    }

    public static function profile(Student $s): array
    {
        return [
            'id' => $s->id, 'phone' => Phone::mask($s->phone), 'name' => $s->name, 'consent_state' => $s->consent_state,
            'minor' => $s->isMinor(), 'next' => $s->nextStep(),
            'expert' => (bool) $s->expert_reviewer, // Sprint 17A: shows "Looks right" next to "Report a problem"
            'language' => StudentProfile::query()->where('student_id', $s->id)->value('language') ?? 'en', // Sprint 24A
        ];
    }
}
