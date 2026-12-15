<?php

namespace App\Services\Outcomes;

use App\Models\StudyDay;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 15B: adds time on task to the student's day (India date). Each piece is capped so a
 * phone left open does not count as study: 30 min per lesson update, 10 min per practice answer,
 * and a test counts no longer than its paper.
 */
class StudyTime
{
    public const CAPS = ['lesson' => 1800, 'practice' => 600, 'test' => 4 * 3600];

    public function add(int $studentId, string $kind, int $seconds, ?CarbonInterface $at = null, int $answers = 0): void
    {
        $seconds = max(0, min($seconds, self::CAPS[$kind]));
        if ($seconds === 0 && $answers === 0) {
            return;
        }
        $day = ($at ?? now())->copy()->timezone('Asia/Kolkata')->toDateString();
        $col = "{$kind}_seconds";
        DB::transaction(function () use ($studentId, $day, $col, $seconds, $answers) {
            $row = StudyDay::query()->where('student_id', $studentId)->whereDate('day', $day)->lockForUpdate()->first()
                ?? StudyDay::query()->create(['student_id' => $studentId, 'day' => $day]);
            $row->increment($col, $seconds, ['answers' => $row->answers + $answers]);
        });
    }
}
