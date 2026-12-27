<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 26A: one security event (blocked code request, account lock, new staff device…). */
class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['type', 'severity', 'ip', 'subject', 'detail'];

    protected function casts(): array
    {
        return ['detail' => 'array', 'created_at' => 'datetime'];
    }
}
