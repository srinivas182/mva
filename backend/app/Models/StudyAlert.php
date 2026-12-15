<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 15B: an early warning that a student has gone quiet or slowed down a lot. */
class StudyAlert extends Model
{
    protected $fillable = ['student_id', 'reason', 'day', 'details', 'notified_at', 'resolved_at', 'resolved_by', 'resolution'];

    protected function casts(): array
    {
        return ['day' => 'date', 'details' => 'array', 'notified_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
