<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10C: "Talk to the counsellor" from a mentor or lecturer: a reason category only, for HQ (Sprint 11: the counsellor portal). */
class CounsellorReferral extends Model
{
    public const REASONS = [
        'asked_for_help' => 'The student asked to talk to someone',
        'seems_withdrawn' => 'Seems withdrawn or quiet for a while',
        'exam_stress' => 'Seems stressed about exams',
        'home_or_family' => 'Mentioned something at home',
        'other' => 'Something else worries me',
    ];

    protected $fillable = ['student_id', 'referred_by', 'referrer_role', 'reason', 'status', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }
}
