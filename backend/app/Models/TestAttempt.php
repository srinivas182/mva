<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One sitting of a chapter test, weekly test or mock. The paper is frozen when it starts. */
class TestAttempt extends Model
{
    protected $fillable = [
        'batch_test_id', 'exam_day_id',
        'student_id', 'exam_id', 'kind', 'unit_id', 'plan_task_id', 'title', 'paper', 'minutes', 'started_at', 'deadline_at',
        'submitted_at', 'late', 'status', 'score', 'max_score', 'analysis',
    ];

    protected function casts(): array
    {
        return [
            'paper' => 'array', 'analysis' => 'array', 'late' => 'boolean',
            'started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime',
        ];
    }

    public function responses(): HasMany
    {
        return $this->hasMany(TestResponse::class)->orderBy('position');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
