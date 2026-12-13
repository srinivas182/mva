<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A public website page made of blocks. */
class SitePage extends Model
{
    protected $fillable = ['slug', 'title', 'description', 'blocks', 'published_at', 'updated_by'];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'published_at' => 'datetime'];
    }
}
