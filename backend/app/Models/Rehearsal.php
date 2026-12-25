<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 20B: one of the five exam-day rehearsals in the last eight weeks before the exam. */
class Rehearsal extends Model
{
    protected $fillable = ['student_id', 'exam_id', 'exam_date', 'number', 'planned_on', 'test_attempt_id', 'debrief', 'debriefed_at'];

    protected function casts(): array
    {
        return ['exam_date' => 'date', 'planned_on' => 'date', 'debrief' => 'array', 'debriefed_at' => 'datetime'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'test_attempt_id');
    }
}
