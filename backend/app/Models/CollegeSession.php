<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 23B: a session run by the college's own staff (common, one-on-one or live doubts). */
class CollegeSession extends Model
{
    public const KINDS = ['common', 'one_on_one', 'live_doubts'];

    protected $fillable = ['batch_id', 'lecturer_id', 'student_id', 'kind', 'title', 'starts_at', 'minutes', 'place', 'link', 'focus', 'status', 'notes', 'reminded'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'focus' => 'array', 'reminded' => 'boolean'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    public function doubts(): HasMany
    {
        return $this->hasMany(SessionDoubt::class);
    }
}
