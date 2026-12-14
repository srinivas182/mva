<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10B: the trap a lecturer picks for the batch this week; Gargi uses it in the night tip. */
class BatchTrap extends Model
{
    protected $fillable = ['batch_id', 'question_id', 'note', 'week_of', 'set_by'];

    protected function casts(): array
    {
        return ['week_of' => 'date:Y-m-d'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
