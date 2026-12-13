<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone or web browser a student signed in on. One active phone at a time. */
class StudentDevice extends Model
{
    protected $fillable = ['student_id', 'device_uid', 'platform', 'kind', 'model', 'app_version', 'bound_at', 'last_seen_at', 'revoked_at', 'revoked_reason'];

    protected function casts(): array
    {
        return ['bound_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
