<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10C: a mentor's own weekly record, which later mentors see on handover. Never shown to lecturers or the student. */
class MentorCheckin extends Model
{
    protected $fillable = ['mentor_id', 'student_id', 'week_of', 'text'];

    protected function casts(): array
    {
        return ['week_of' => 'date'];
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
