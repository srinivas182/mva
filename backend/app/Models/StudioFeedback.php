<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Sprint 28B: staff feedback pinned to one asset of a topic (and, optionally, one question or scene). */
class StudioFeedback extends Model
{
    protected $table = 'studio_feedback';

    protected $fillable = ['topic_id', 'asset', 'target_type', 'target_id', 'anchor', 'text', 'user_id', 'assigned_to', 'due_on', 'status', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'resolved_at' => 'datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
