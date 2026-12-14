<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 10B: a test a lecturer sets for a batch, open in a time window. */
class BatchTest extends Model
{
    protected $fillable = ['batch_id', 'kind', 'exam_id', 'unit_id', 'title', 'opens_at', 'closes_at', 'created_by'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime'];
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

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class);
    }

    public function state(): string
    {
        return now()->lt($this->opens_at) ? 'upcoming' : (now()->lt($this->closes_at) ? 'open' : 'closed');
    }
}
