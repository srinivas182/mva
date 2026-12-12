<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Permanent record of who approved, rejected or asked for changes, on which version. */
class ReviewDecision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['version', 'decision', 'comment', 'user_id'];

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
