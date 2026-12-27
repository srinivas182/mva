<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 26A: a browser a staff member has signed in from (a new one triggers an alert). */
class StaffDevice extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'fingerprint', 'label', 'ip', 'first_seen_at', 'last_seen_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
