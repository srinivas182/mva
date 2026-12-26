<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's response to one question of a test (saved as they go, scored on submit). */
class TestResponse extends Model
{
    protected $fillable = ['test_attempt_id', 'question_id', 'position', 'answer', 'marked', 'visited', 'seconds', 'correct', 'partial', 'marks'];

    protected function casts(): array
    {
        return ['answer' => 'array', 'marked' => 'boolean', 'visited' => 'boolean', 'correct' => 'boolean', 'partial' => 'boolean'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
