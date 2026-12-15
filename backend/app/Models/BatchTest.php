<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 10B: a test a lecturer sets for a batch, open in a time window. */
class BatchTest extends Model
{
    protected $fillable = ['batch_id', 'kind', 'mode', 'lab_code', 'exam_id', 'unit_id', 'title', 'opens_at', 'closes_at', 'started_at', 'minutes', 'paper', 'created_by'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'started_at' => 'datetime', 'paper' => 'array'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function joins(): HasMany
    {
        return $this->hasMany(BatchTestJoin::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class);
    }

    /** Lab mode (Sprint 14A): "waiting" until the lecturer presses Start. */
    public function state(): string
    {
        if ($this->mode === 'lab' && $this->started_at === null) {
            return now()->lt($this->closes_at) ? 'waiting' : 'closed';
        }

        return now()->lt($this->opens_at) ? 'upcoming' : (now()->lt($this->closes_at) ? 'open' : 'closed');
    }
}
