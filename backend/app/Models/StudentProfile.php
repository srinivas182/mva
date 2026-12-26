<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the student prepares for and how they like to study (set in onboarding). */
class StudentProfile extends Model
{
    public const CHOICES = ['neet' => 'NEET', 'jee' => 'JEE (Main + Advanced)', 'both' => 'NEET and JEE'];

    public const CLASSES = ['class_11' => 'Class 11', 'class_12' => 'Class 12', 'repeater' => 'Finished Class 12 (repeater)'];

    protected $fillable = ['student_id', 'exam_choice', 'class_level', 'exam_year', 'daily_minutes', 'tip_morning', 'tip_night', 'quiet_start', 'quiet_end', 'notifications_ok', 'share_marks', 'state', 'district', 'onboarded_at', 'college_target_id', 'daily_goal', 'last_score', 'last_score_year', 'first_ten', 'admission_profile', 'whatsapp_ok', 'whatsapp_practice', 'whatsapp_hour', 'shoutout_ok', 'language'];

    /** Sprint 19E: finished Class 12 and preparing again. */
    public function isRepeater(): bool
    {
        return $this->class_level === 'repeater';
    }

    protected function casts(): array
    {
        return ['notifications_ok' => 'boolean', 'share_marks' => 'boolean', 'whatsapp_ok' => 'boolean', 'whatsapp_practice' => 'boolean', 'shoutout_ok' => 'boolean', 'onboarded_at' => 'datetime', 'first_ten' => 'array', 'admission_profile' => 'array'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Diagnostic tracks for the choice: NEET, JEE, or both. */
    public function tracks(): array
    {
        return $this->exam_choice === 'both' ? ['neet', 'jee'] : [$this->exam_choice];
    }
}
