<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An expert's note at a moment in a video, tied to the segment (scene) playing then. */
class VideoNote extends Model
{
    protected $fillable = ['lesson_video_id', 'segment_key', 'at_seconds', 'note', 'user_id', 'resolved_at'];

    protected function casts(): array
    {
        return ['at_seconds' => 'float', 'resolved_at' => 'datetime'];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(LessonVideo::class, 'lesson_video_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
