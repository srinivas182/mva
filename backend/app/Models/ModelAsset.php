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
        'review_note', 'uploaded_by', 'reviewed_by', 'reviewed_at', 'paused', 'source_url', 'licence', 'credit',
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

    /**
     * Sprint 16D: licences MVA can use in a paid product. NonCommercial, NoDerivatives and ShareAlike
     * licences are refused (we sell the course, we cut and label models, and lessons are not CC-licensed).
     */
    public const LICENCES = [
        'cc0' => 'CC0 (public domain dedication)',
        'public_domain' => 'Public domain',
        'cc_by_4' => 'CC BY 4.0',
        'cc_by_3' => 'CC BY 3.0',
        'purchased' => 'Bought or generated under our licence (CGTrader)',
        'own' => 'Made by MVA',
    ];

    public const NEEDS_CREDIT = ['cc_by_4', 'cc_by_3'];

    /** The line shown in a lesson's credits, or null when no credit is needed. */
    public function creditLine(): ?string
    {
        if (! in_array($this->licence, self::NEEDS_CREDIT, true)) {
            return null;
        }
        $licence = $this->licence === 'cc_by_3' ? 'CC BY 3.0' : 'CC BY 4.0';

        return trim("3D model “{$this->name}” by {$this->credit}, {$licence}".($this->source_url ? " ({$this->source_url})" : '').'. Labels and colours changed by MVA.');
    }

    /** Why the licence information is not ready for approval, or null. */
    public function licenceProblem(): ?string
    {
        if (str_starts_with((string) $this->source, 'cgtrader')) {
            return null; // bought or generated under the CGTrader account
        }
        if (! $this->licence || ! array_key_exists($this->licence, self::LICENCES)) {
            return 'Add the licence before approving.';
        }
        if (in_array($this->licence, self::NEEDS_CREDIT, true) && (! $this->credit || ! $this->source_url)) {
            return 'A CC BY model needs the author’s name and the page it came from.';
        }
        if (in_array($this->licence, ['cc0', 'public_domain'], true) && ! $this->source_url) {
            return 'Add the page the model came from, so the licence can be checked later.';
        }

        return null;
    }
}
