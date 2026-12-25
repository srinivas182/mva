<?php

namespace App\Services\Learning;

use App\Models\BatchFaculty;
use App\Models\BatchStudent;
use App\Models\Doubt;

/**
 * Sprint 20D: where a doubt goes when the AI teacher is unsure or the student is not satisfied.
 *
 * A student in a college batch reaches that batch's lecturer for the subject first; the lecturer
 * answers in the faculty portal and the student sees the lecturer's name. Anything not answered in
 * 24 hours (or from a student without a batch) goes to MVA's subject experts. Only study doubts are
 * ever routed: wellbeing messages stay private and are never shown to lecturers or experts.
 */
class DoubtRouting
{
    public const LECTURER_HOURS = 24;

    /** Subjects that a lecturer of the other name also teaches (NEET Biology is often split). */
    private const SAME = ['Botany' => 'Biology', 'Zoology' => 'Biology', 'Maths' => 'Mathematics'];

    public function route(Doubt $doubt): void
    {
        if ($doubt->kind !== 'study' || $doubt->status !== 'flagged' || $doubt->lecturer_id) {
            return;
        }
        $batches = BatchStudent::query()->where('student_id', $doubt->student_id)->where('status', 'active')->pluck('batch_id');
        if ($batches->isEmpty()) {
            return;
        }
        $subject = self::SAME[$doubt->subject] ?? $doubt->subject;
        $faculty = BatchFaculty::query()->with('subject:id,name')->whereIn('batch_id', $batches)->get()
            ->first(fn (BatchFaculty $f) => (self::SAME[$f->subject?->name] ?? $f->subject?->name) === $subject);
        if ($faculty) {
            $doubt->forceFill(['batch_id' => $faculty->batch_id, 'lecturer_id' => $faculty->user_id, 'lecturer_until' => now()->addHours(self::LECTURER_HOURS)]);
        }
    }
}
