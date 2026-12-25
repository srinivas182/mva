<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 18D: one improvement-promise claim (free month granted, mentor review pending or done). */
class PromiseClaim extends Model
{
    protected $fillable = ['student_id', 'exam_id', 'readiness_before', 'readiness_now', 'weeks_on_plan', 'subscription_id', 'review_status', 'review_note', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
