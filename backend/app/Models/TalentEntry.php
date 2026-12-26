<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 22E: one student's go at a talent search, with its light-proctoring signals. */
class TalentEntry extends Model
{
    protected $fillable = ['talent_search_id', 'student_id', 'test_attempt_id', 'away_count', 'flags', 'cleared', 'score', 'max_score', 'award', 'awarded_at'];

    protected function casts(): array
    {
        return ['flags' => 'array', 'cleared' => 'boolean', 'awarded_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'test_attempt_id');
    }
}
