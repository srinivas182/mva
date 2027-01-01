<?php

namespace App\Services\Learning;

use App\Models\AppSetting;

/**
 * The AI teachers (approved 13 Dec 2026): one per subject, named after India's first
 * scientists, plus Gargi the coach. Always presented as AI teachers named after the scholar.
 * HQ sets each teacher's narration voice for English and Kannada on HQ → Teachers; blank fields
 * use the main voices from HQ → Voice. Sprint 27: no avatars (HeyGen removed).
 */
class Teachers
{
    public const KEYS = ['physics', 'chemistry', 'biology', 'maths', 'coach'];

    private const SUBJECT_KEY = ['physics' => 'physics', 'chemistry' => 'chemistry', 'biology' => 'biology', 'botany' => 'biology', 'zoology' => 'biology', 'mathematics' => 'maths', 'maths' => 'maths'];

    public static function keyFor(?string $subject): string
    {
        return self::SUBJECT_KEY[mb_strtolower(trim((string) $subject))] ?? 'coach';
    }

    /** @return array<string, array{key:string, name:string, subject:string, tribute:string, voice:?string, voice_kn:?string}> */
    public static function all(): array
    {
        $media = (array) AppSetting::get('teachers.media', []);
        $base = [
            'physics' => ['subject' => 'Physics'] + config('teachers.subjects.physics'),
            'chemistry' => ['subject' => 'Chemistry'] + config('teachers.subjects.chemistry'),
            'biology' => ['subject' => 'Biology'] + config('teachers.subjects.biology'),
            'maths' => ['subject' => 'Maths'] + config('teachers.subjects.mathematics'),
            'coach' => ['subject' => 'Coach'] + config('teachers.coach'),
        ];
        $out = [];
        foreach ($base as $key => $t) {
            $m = (array) ($media[$key] ?? []);
            $out[$key] = [
                'key' => $key, 'name' => $t['name'], 'subject' => $t['subject'], 'tribute' => $t['tribute'],
                'voice' => ($m['voice'] ?? null) ?: null, 'voice_kn' => ($m['voice_kn'] ?? null) ?: null,
            ];
        }

        return $out;
    }

    public static function forSubject(?string $subject): array
    {
        return self::all()[self::keyFor($subject)];
    }

    public static function save(array $media): void
    {
        $clean = [];
        foreach (self::KEYS as $key) {
            $clean[$key] = array_map(fn ($v) => $v === null ? null : trim((string) $v), array_intersect_key((array) ($media[$key] ?? []), array_flip(['voice', 'voice_kn'])));
        }
        AppSetting::put('teachers.media', $clean);
    }
}
