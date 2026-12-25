<?php

namespace App\Models;

use App\Services\Content\QuestionIndex;
use App\Support\TextFingerprint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PastQuestion extends Model
{
    protected $fillable = [
        'past_paper_id', 'number', 'stem', 'options', 'answer', 'topic_id', 'pattern_name', 'difficulty', 'concept',
        'fingerprint', 'needs_review', 'review_reason', 'tagged_by', 'solution_steps', 'solution_trap', 'solution_status',
    ];

    protected function casts(): array
    {
        return ['options' => 'array', 'needs_review' => 'boolean', 'solution_steps' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (PastQuestion $q) {
            $q->fingerprint = TextFingerprint::hash($q->stem.' '.implode(' ', $q->options ?? []));
            $q->skeleton = TextFingerprint::skeleton((string) $q->stem);
        });
        static::saved(function (PastQuestion $q) {
            if ($q->wasRecentlyCreated || $q->wasChanged(['stem', 'options'])) {
                app(QuestionIndex::class)->index('p', $q->id, QuestionIndex::pastText($q));
            }
        });
        static::deleted(fn (PastQuestion $q) => app(QuestionIndex::class)->forget('p', $q->id));
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(PastPaper::class, 'past_paper_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
