<?php

namespace App\Services\Messaging;

use App\Models\PushToken;
use App\Models\Student;
use App\Services\Learning\Tips;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sprint 12A: a push notification to a student's phones (Expo). Respects the student's choice
 * and quiet hours unless $urgent (a booked session about to start, a counsellor calling back).
 */
class Push
{
    public function toStudent(Student $student, string $title, string $body, array $data = [], string $channel = 'tips', bool $urgent = false): string
    {
        $p = $student->profile;
        if (! $urgent && (! $p?->notifications_ok || ($p && Tips::quiet($p->quiet_start, $p->quiet_end, CarbonImmutable::now('Asia/Kolkata')->format('H:i'))))) {
            return 'skipped';
        }
        $tokens = PushToken::query()->where('student_id', $student->id)->pluck('token');
        if ($tokens->isEmpty()) {
            return 'no_token';
        }
        $messages = $tokens->map(fn ($to) => ['to' => $to, 'title' => $title, 'body' => Str::limit($body, 230), 'sound' => 'default', 'channelId' => $channel, 'data' => $data])->values()->all();
        try {
            $headers = config('services.expo.access_token') ? ['Authorization' => 'Bearer '.config('services.expo.access_token')] : [];

            return Http::timeout(10)->withHeaders($headers)->acceptJson()->post(Tips::PUSH_URL, $messages)->successful() ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            Log::warning('Push failed', ['student' => $student->id, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }
}
