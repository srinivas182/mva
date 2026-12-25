<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One sitting of practice: a chapter's ladder, a revision, or a mistake-fixing round. */
class PracticeSession extends Model
{
    protected $fillable = [
        'student_id', 'unit_id', 'plan_task_id', 'kind', 'level_start', 'level', 'level_best', 'size', 'queue',
        'current_question_id', 'status', 'seconds', 'summary', 'completed_at', 'steps',
    ];

    protected function casts(): array
    {
        return ['steps' => 'array', 'queue' => 'array', 'summary' => 'array', 'completed_at' => 'datetime'];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PracticeAttempt::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
