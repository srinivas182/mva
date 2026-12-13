<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A field test: testers open one link on their own phone and play the same lessons from each
 * provider in turn; the page measures start time, buffering and quality.
 */
class PlaybackTest extends Model
{
    /** "mva" is our own HLS served from the MVA server, as a baseline. */
    public const PROVIDERS = ['bunny' => 'Bunny Stream', 'vdocipher' => 'VdoCipher', 'mva' => 'MVA server (baseline)'];

    public const NETWORKS = ['jio' => 'Jio', 'airtel' => 'Airtel', 'vi' => 'Vi', 'bsnl' => 'BSNL', 'wifi' => 'Wi-Fi', 'other' => 'Other'];

    protected $fillable = ['title', 'code', 'video_ids', 'providers', 'watch_seconds', 'is_open', 'created_by'];

    protected function casts(): array
    {
        return ['video_ids' => 'array', 'providers' => 'array', 'is_open' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $t) => $t->code ??= Str::lower(Str::random(24)));
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PlaybackSession::class);
    }

    public function link(): string
    {
        return url('/t/'.$this->code);
    }
}
