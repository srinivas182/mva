<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 12D: a booked session with a counsellor (phone, video or chat). */
class CounsellingSession extends Model
{
    protected $fillable = ['student_id', 'counsellor_id', 'starts_at', 'minutes', 'mode', 'status', 'video_url', 'reminded_at', 'cancelled_by', 'reschedules'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function counsellor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counsellor_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CounsellingMessage::class);
    }

    /** Chat is open from 5 minutes before the start until 15 minutes after the end. */
    public function chatOpen(): bool
    {
        return $this->mode === 'chat' && $this->status === 'booked'
            && now()->between($this->starts_at->copy()->subMinutes(5), $this->starts_at->copy()->addMinutes($this->minutes + 15));
    }
}
