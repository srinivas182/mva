<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 12C: a counsellor's qualifications (checked by HQ) and whether they are on duty. */
class CounsellorProfile extends Model
{
    protected $fillable = ['user_id', 'qualification', 'registration_no', 'languages', 'phone', 'verified_at', 'verified_by', 'on_duty', 'overnight'];

    protected function casts(): array
    {
        return ['languages' => 'array', 'phone' => 'encrypted', 'verified_at' => 'datetime', 'on_duty' => 'boolean', 'overnight' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
