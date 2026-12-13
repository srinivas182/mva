<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A public website page made of blocks. */
class SitePage extends Model
{
    protected $fillable = ['slug', 'title', 'description', 'blocks', 'theme', 'published_at', 'updated_by'];

    public function versions(): HasMany
    {
        return $this->hasMany(SitePageVersion::class);
    }

    protected function casts(): array
    {
        return ['blocks' => 'array', 'published_at' => 'datetime'];
    }
}
