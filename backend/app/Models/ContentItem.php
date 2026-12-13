<?php

namespace App\Models;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\Concerns\Reviewable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item of a topic pack (notes, flashcards, tips, traps, examiner card, lesson script). */
class ContentItem extends Model
{
    use Reviewable;

    protected $attributes = ['version' => 1];

    protected $fillable = [
        'topic_group_id', 'topic_id', 'type', 'body', 'status', 'version', 'checks', 'provider', 'generation_run_id', 'paused',
    ];

    protected function casts(): array
    {
        return [
            'type' => ContentType::class,
            'status' => ReviewStatus::class,
            'body' => 'array',
            'checks' => 'array',
            'paused' => 'boolean',
        ];
    }

    public function snapshotFields(): array
    {
        return ['type', 'body', 'status'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TopicGroup::class, 'topic_group_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** Plain text used for readability and syllabus checks. */
    public function plainText(): string
    {
        $flatten = function (mixed $value) use (&$flatten): string {
            return is_array($value) ? implode("\n", array_map($flatten, $value)) : (string) $value;
        };

        return $flatten($this->body);
    }
}
