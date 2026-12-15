<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 15C: a pilot with locked success criteria, baseline and endline checks. */
class Pilot extends Model
{
    protected $fillable = ['name', 'exam_id', 'status', 'demo', 'starts_on', 'weeks', 'window_days', 'criteria', 'papers', 'locked_at', 'ended_at', 'created_by'];

    protected function casts(): array
    {
        return ['demo' => 'boolean', 'starts_on' => 'date', 'criteria' => 'array', 'papers' => 'array', 'locked_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(PilotBatch::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(PilotStudent::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(PilotFeedback::class);
    }

    public function start(): ?CarbonImmutable
    {
        return $this->starts_on ? CarbonImmutable::parse($this->starts_on->toDateString(), 'Asia/Kolkata') : null;
    }

    public function endlineOn(): ?CarbonImmutable
    {
        return $this->start()?->addWeeks($this->weeks);
    }

    /** Which check is open on a day: baseline in the first window, endline from week N for a window. */
    public function openCheck(?CarbonImmutable $day = null): ?string
    {
        $day ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        if ($this->status !== 'running' || ! $this->start()) {
            return null;
        }
        if ($day->betweenIncluded($this->start(), $this->start()->addDays($this->window_days - 1))) {
            return 'baseline';
        }
        if ($day->betweenIncluded($this->endlineOn(), $this->endlineOn()->addDays($this->window_days - 1))) {
            return 'endline';
        }

        return null;
    }

    /** Feedback opens a week before the endline and closes with the endline window. */
    public function feedbackOpen(?CarbonImmutable $day = null): bool
    {
        $day ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        return $this->status === 'running' && $this->start() !== null
            && $day->betweenIncluded($this->endlineOn()->subDays(7), $this->endlineOn()->addDays($this->window_days - 1));
    }
}
