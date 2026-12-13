<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One tester playing one lesson from one provider. */
class PlaybackSession extends Model
{
    protected $fillable = [
        'playback_test_id', 'lesson_video_id', 'provider', 'tester', 'place', 'network', 'phone', 'connection',
        'startup_ms', 'stalls', 'stall_ms', 'watched_seconds', 'avg_height', 'min_height', 'failed', 'error',
        'readable', 'smooth', 'comment', 'user_agent',
    ];

    protected function casts(): array
    {
        return ['connection' => 'array', 'failed' => 'boolean', 'readable' => 'boolean'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(PlaybackTest::class, 'playback_test_id');
    }
}
