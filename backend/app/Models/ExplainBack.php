<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 18C: one "explain it back" by a student (never a mark). */
class ExplainBack extends Model
{
    protected $fillable = ['student_id', 'question_id', 'practice_attempt_id', 'text', 'verdict', 'feedback'];

    protected function casts(): array
    {
        return ['feedback' => 'array'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
