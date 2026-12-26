<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 23A: a lecturer's question of the day for a batch. */
class BatchQuestion extends Model
{
    protected $fillable = ['batch_id', 'question_id', 'created_by', 'day', 'send_at', 'reveal_at', 'status'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(BatchQuestionAnswer::class);
    }
}
