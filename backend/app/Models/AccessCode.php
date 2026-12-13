<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A code from HQ for a school, partner or scholarship: a package for a number of days. */
class AccessCode extends Model
{
    protected $fillable = ['code', 'package_id', 'days', 'max_uses', 'uses', 'batch', 'expires_at', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
