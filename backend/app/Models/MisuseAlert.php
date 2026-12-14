<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 9E: something about a partner or its code that HQ should look at. */
class MisuseAlert extends Model
{
    protected $fillable = ['rule', 'severity', 'partner_id', 'fingerprint', 'summary', 'evidence', 'status', 'auto_held', 'action', 'note', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'auto_held' => 'boolean', 'resolved_at' => 'datetime'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
