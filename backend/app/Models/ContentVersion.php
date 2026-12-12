<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ContentVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['version', 'snapshot', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function versionable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
