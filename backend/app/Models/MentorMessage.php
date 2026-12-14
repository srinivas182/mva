<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10C: a cheer card, a short note or a goal from a mentor to a student. */
class MentorMessage extends Model
{
    protected $fillable = ['mentor_id', 'student_id', 'kind', 'card', 'text', 'metric', 'target', 'student_target', 'goal_status', 'week_of', 'seen_at', 'answered_at'];

    protected function casts(): array
    {
        return ['week_of' => 'date', 'seen_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
