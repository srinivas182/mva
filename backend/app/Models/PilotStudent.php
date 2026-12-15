<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 15C. */
class PilotStudent extends Model
{
    protected $table = 'pilot_students';

    protected $fillable = ['pilot_id', 'student_id', 'group', 'baseline_attempt_id', 'endline_attempt_id', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function baseline(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'baseline_attempt_id');
    }

    public function endline(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'endline_attempt_id');
    }

    public function pilot(): BelongsTo
    {
        return $this->belongsTo(Pilot::class);
    }
}
