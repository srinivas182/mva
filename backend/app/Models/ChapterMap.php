<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 19B: links between a chapter's topics: [{source, target, label}] by topic id. */
class ChapterMap extends Model
{
    protected $fillable = ['unit_id', 'links', 'status', 'provider'];

    protected function casts(): array
    {
        return ['links' => 'array'];
    }
}
