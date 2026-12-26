<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 23E: a past MVA student who volunteers as a mentor, checked by HQ. */
class AlumniProfile extends Model
{
    protected $fillable = ['user_id', 'district', 'state', 'languages', 'now_studying', 'exam', 'exam_year', 'story', 'max_students', 'verified_at', 'verified_by', 'active'];

    protected function casts(): array
    {
        return ['languages' => 'array', 'verified_at' => 'datetime', 'active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
