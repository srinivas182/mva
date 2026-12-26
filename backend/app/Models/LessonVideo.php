<?php

namespace App\Models;

use App\Models\Concerns\Reviewable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lesson video or a short trap clip.
 * Status: draft → building → ready (or failed) → in_review → approved / changes_requested.
 *
 * plan: ordered segments [{key, type, label, scene_index?, hash, path, duration, start, captions[], state}]
 * output: {master, mp4, captions, duration, bytes, renditions}
 * costs: {tts_characters, avatar_seconds, render_seconds, storage_bytes} for the last build, plus totals
 */
class LessonVideo extends Model
{
    use Reviewable;

    protected $attributes = ['version' => 0, 'status' => 'draft'];

    protected $fillable = [
        'content_item_id', 'kind', 'trap_index', 'title', 'status', 'version', 'sample', 'settings', 'plan', 'output',
        'costs', 'progress', 'error', 'built_at', 'updated_by', 'language',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array', 'plan' => 'array', 'output' => 'array', 'costs' => 'array', 'progress' => 'array',
            'sample' => 'boolean', 'built_at' => 'datetime',
        ];
    }

    public function snapshotFields(): array
    {
        return ['plan', 'output', 'settings', 'status'];
    }

    public function script(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id');
    }

    public function hostings(): HasMany
    {
        return $this->hasMany(VideoHosting::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(VideoNote::class)->orderBy('at_seconds');
    }

    public function workDir(): string
    {
        return "videos/{$this->id}";
    }

    /** The segment playing at a time in the finished video. */
    public function segmentAt(float $seconds): ?array
    {
        foreach ($this->plan ?? [] as $segment) {
            if ($seconds >= ($segment['start'] ?? 0) && $seconds < ($segment['start'] ?? 0) + ($segment['duration'] ?? 0)) {
                return $segment;
            }
        }

        return null;
    }
}
