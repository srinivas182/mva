<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Sprint 28B: "needs update" — an asset of a topic depends on another asset that changed. The mark
 * stops counting as soon as the asset itself is changed or rebuilt after it (see Studio::summaries).
 */
class StudioUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['topic_id', 'asset', 'because'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
