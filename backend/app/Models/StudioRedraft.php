<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Sprint 28B: an AI redraft made from feedback, waiting for a person to accept or discard it. */
class StudioRedraft extends Model
{
    protected $fillable = ['topic_id', 'asset', 'target_type', 'target_id', 'from_version', 'current', 'proposed', 'summary', 'feedback_ids', 'report_ids', 'status', 'user_id', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['current' => 'array', 'proposed' => 'array', 'feedback_ids' => 'array', 'report_ids' => 'array', 'decided_at' => 'datetime'];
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
}
