<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sprint 13: one item from an upload (a question, a set of notes, a past paper or a model).
 *
 * draft → checking → in_review (waits for HQ) or live (passed every check from a trusted
 * contributor, so it is live while HQ still approves) → approved, changes_requested or rejected.
 */
class ContributionItem extends Model
{
    public const OPEN = ['checking', 'in_review', 'live'];

    protected $fillable = [
        'contribution_id', 'user_id', 'kind', 'position', 'topic_id', 'pattern_id', 'level', 'payload', 'figure_path', 'status',
        'quality', 'quality_passed', 'fills_gap', 'hq_note', 'decided_by', 'decided_at', 'question_id', 'content_item_id',
        'model_asset_id', 'past_paper_id', 'honorarium', 'honorarium_paid_at', 'honorarium_reference',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array', 'quality' => 'array', 'quality_passed' => 'boolean', 'fills_gap' => 'boolean',
            'decided_at' => 'datetime', 'honorarium' => 'decimal:2', 'honorarium_paid_at' => 'datetime',
        ];
    }

    public function contribution(): BelongsTo
    {
        return $this->belongsTo(Contribution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function pattern(): BelongsTo
    {
        return $this->belongsTo(Pattern::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
