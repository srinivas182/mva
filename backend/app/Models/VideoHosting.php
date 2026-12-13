<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A lesson video copied to an outside video host (Bunny Stream or VdoCipher). */
class VideoHosting extends Model
{
    public const PROVIDERS = ['bunny' => 'Bunny Stream', 'vdocipher' => 'VdoCipher'];

    protected $fillable = ['lesson_video_id', 'provider', 'remote_id', 'status', 'source_version', 'meta', 'error'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(LessonVideo::class, 'lesson_video_id');
    }

    /** True when the host has the latest build of the video. */
    public function isCurrent(): bool
    {
        return $this->status === 'ready' && $this->source_version === $this->video?->version;
    }
}
