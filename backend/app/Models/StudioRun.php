<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 28C: one "run" of a chapter's missing content, with the estimate shown before it and a budget cap. */
class StudioRun extends Model
{
    protected $fillable = ['unit_id', 'topic_ids', 'estimate', 'budget', 'status', 'started_by', 'finished_at'];

    protected function casts(): array
    {
        return ['topic_ids' => 'array', 'estimate' => 'array', 'budget' => 'float', 'finished_at' => 'datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** Usage rows made for this run carry this source, so its spend is known exactly. */
    public function source(): string
    {
        return "studio:{$this->id}";
    }
}
