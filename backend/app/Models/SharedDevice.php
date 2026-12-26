<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 23F: a tablet shared at home (family) or a college lab computer (lab). */
class SharedDevice extends Model
{
    protected $fillable = ['device_uid', 'kind', 'platform', 'model', 'partner_id', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(SharedDeviceMember::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
