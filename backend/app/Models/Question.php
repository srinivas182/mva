<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use App\Models\Concerns\Reviewable;
use App\Services\Content\QuestionIndex;
use App\Support\TextFingerprint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A generated practice question. It is flagged for the reviewer when any automatic check
 * fails (independent solve disagrees, near-duplicate, out of syllabus, hard to read).
 */
class Question extends Model
{
    use Reviewable;

    protected $attributes = ['version' => 1];

    protected $fillable = [
        'topic_id', 'passage_id', 'pattern_id', 'level', 'answer_type', 'stem', 'options', 'lists', 'numerical_answer', 'tolerance',
        'hints', 'solution_steps', 'concept', 'estimated_seconds', 'fingerprint', 'status', 'flagged', 'checks',
        'version', 'source', 'provider', 'generation_run_id', 'paused', 'contributor_id', 'figure_path', 'signals', 'signals_at', 'scene',
        'translations', // Sprint 24C
    ];

    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'options' => 'array',
            'lists' => 'array',
            'hints' => 'array',
            'solution_steps' => 'array',
            'scene' => 'array',
            'translations' => 'array',
            'checks' => 'array',
            'flagged' => 'boolean',
            'paused' => 'boolean',
            'signals' => 'array',
            'signals_at' => 'datetime',
            'numerical_answer' => 'float',
            'tolerance' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Question $q) {
            $q->fingerprint = TextFingerprint::hash($q->comparableText());
            // Sprint 16B: same question with new numbers = same skeleton; one template or one skeleton = one family.
            $q->skeleton = TextFingerprint::skeleton($q->stem);
            $q->family_key = QuestionIndex::familyOf($q);
        });
        static::saved(function (Question $q) {
            if ($q->wasRecentlyCreated || $q->wasChanged(['stem', 'options'])) {
                app(QuestionIndex::class)->index('q', $q->id, $q->comparableText());
            }
        });
        static::deleted(fn (Question $q) => app(QuestionIndex::class)->forget('q', $q->id));
    }

    public function snapshotFields(): array
    {
        return [
            'level', 'answer_type', 'stem', 'options', 'lists', 'numerical_answer', 'tolerance', 'hints', 'solution_steps',
            'concept', 'status',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** Sprint 21A: the passage (question stem) this question belongs to, if any. */
    public function passage(): BelongsTo
    {
        return $this->belongsTo(Passage::class);
    }

    public function pattern(): BelongsTo
    {
        return $this->belongsTo(Pattern::class);
    }

    public function comparableText(): string
    {
        $options = collect($this->options ?? [])->pluck('text')->implode(' ');

        return trim($this->stem.' '.$options);
    }

    public function correctKey(): string
    {
        if (in_array($this->answer_type, ['single', 'multiple', 'match'], true)) {
            return collect($this->options ?? [])->where('is_correct', true)->pluck('label')->sort()->implode(',');
        }

        return (string) $this->numerical_answer;
    }

    /** Shape expected by the AI service. */
    public function toAi(): array
    {
        return [
            'pattern_code' => $this->pattern?->code ?? 'manual',
            'level' => $this->level,
            'answer_type' => $this->answer_type,
            'stem' => $this->stem,
            'options' => $this->options ?? [],
            'numerical_answer' => $this->numerical_answer,
            'tolerance' => $this->tolerance,
            'hints' => $this->hints ?: ['-'],
            'solution_steps' => $this->solution_steps ?: ['-'],
            'concept' => (string) $this->concept,
            'estimated_seconds' => $this->estimated_seconds,
        ];
    }

    /**
     * Sprint 24C: the question in another language for the student (stem, options by label, passage),
     * or null when it has not been written in that language. English is always the final version.
     */
    public function translationFor(string $lang): ?array
    {
        $t = $this->translations[$lang] ?? null;
        if (! is_array($t) || trim((string) ($t['stem'] ?? '')) === '') {
            return null;
        }

        return [
            'stem' => (string) $t['stem'],
            'options' => collect((array) ($t['options'] ?? []))->map(fn ($v) => (string) $v)->all(),
            'passage' => isset($t['passage']) ? (string) $t['passage'] : null,
        ];
    }
}
