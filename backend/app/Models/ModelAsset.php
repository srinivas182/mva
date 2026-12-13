<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A 3D model in the lesson library. Only approved models can be used in published lessons.
 * Statuses: processing → checked (within phone budget) or needs_fix → approved / rejected.
 */
class ModelAsset extends Model
{
    public const LABEL = 'AI-generated 3D illustration';

    protected $fillable = [
        'name', 'subject', 'tags', 'source', 'prompt', 'original_path', 'optimised_path', 'original_bytes',
        'optimised_bytes', 'triangles', 'max_texture', 'parts', 'inspection', 'previews', 'look_check', 'status', 'high_risk', 'label', 'error',
        'review_note', 'uploaded_by', 'reviewed_by', 'reviewed_at', 'paused',
    ];

    protected function casts(): array
    {
        return [
            'paused' => 'boolean', 'tags' => 'array', 'parts' => 'array', 'inspection' => 'array', 'previews' => 'array', 'look_check' => 'array',
            'high_risk' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function request(): HasOne
    {
        return $this->hasOne(ModelRequest::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The file lessons use: the optimised copy when there is one. */
    public function deliveryPath(): string
    {
        return $this->optimised_path ?: $this->original_path;
    }

    public function isReviewable(): bool
    {
        return in_array($this->status, ['checked', 'needs_fix', 'approved', 'rejected'], true);
    }
}
