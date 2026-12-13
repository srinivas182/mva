<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A consent record: what notice version was agreed, by whom, when and how. Kept as evidence. */
class Consent extends Model
{
    protected $fillable = [
        'student_id', 'given_by', 'parent_phone', 'parent_name', 'relation', 'notice_version', 'purposes', 'status',
        'method', 'token_hash', 'sends', 'evidence', 'granted_at', 'withdrawn_at', 'expires_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['purposes' => 'array', 'evidence' => 'array', 'granted_at' => 'datetime', 'withdrawn_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
