<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question the student got wrong. It returns on a spaced schedule until answered right twice. */
class Mistake extends Model
{
    protected $fillable = [
        'student_id', 'question_id', 'unit_id', 'practice_attempt_id', 'cause', 'sure_but_wrong', 'wrong_answer', 'stage',
        'right_in_a_row', 'due_on', 'status', 'fixed_at',
    ];

    protected function casts(): array
    {
        return ['wrong_answer' => 'array', 'sure_but_wrong' => 'boolean', 'due_on' => 'date:Y-m-d', 'fixed_at' => 'datetime'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
