<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One judge's scorecard for a pilot chapter at a gate. */
class GateReview extends Model
{
    public const CRITERIA = [
        'clarity' => 'Concept clarity',
        'visuals' => 'Visual quality compared with leaders',
        'accuracy' => 'Accuracy',
        'playback' => 'Playback on a low-cost phone on 3G',
        'cost' => 'Production time and cost per lesson',
    ];

    protected $fillable = ['gate', 'unit_id', 'user_id', 'scores', 'verdict', 'comment'];

    protected function casts(): array
    {
        return ['scores' => 'array'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
