<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One answer in practice, with how sure the student was and how many hints they used. */
class PracticeAttempt extends Model
{
    protected $fillable = [
        'practice_session_id', 'student_id', 'question_id', 'unit_id', 'level', 'answer', 'correct', 'skipped',
        'confidence', 'hints_used', 'seconds', 'cause', 'client_id',
    ];

    protected function casts(): array
    {
        return ['answer' => 'array', 'correct' => 'boolean', 'skipped' => 'boolean'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PracticeSession::class, 'practice_session_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
