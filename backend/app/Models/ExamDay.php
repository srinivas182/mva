<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 14C: one Mayura Exam Day for one exam. */
class ExamDay extends Model
{
    protected $fillable = ['exam_id', 'title', 'starts_at', 'join_minutes', 'minutes', 'created_by', 'cancelled_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class);
    }

    public function endsAt()
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }

    /** soon (the hour before), open (start window), running (the paper's time), over, cancelled, upcoming. */
    public function state(): string
    {
        if ($this->cancelled_at) {
            return 'cancelled';
        }

        return match (true) {
            now()->lt($this->starts_at->copy()->subHour()) => 'upcoming',
            now()->lt($this->starts_at) => 'soon',
            now()->lt($this->starts_at->copy()->addMinutes($this->join_minutes)) => 'open',
            now()->lt($this->endsAt()) => 'running',
            default => 'over',
        };
    }
}
