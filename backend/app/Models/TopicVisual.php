<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 21D: a topic's visual review: reviewer score, the leader sample it was compared with, and model needs. */
class TopicVisual extends Model
{
    public const NEED_KINDS = ['model', 'rebuild', 'buy_later', 'none'];

    protected $fillable = ['topic_id', 'review_score', 'leader_sample', 'need_kind', 'needs', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
