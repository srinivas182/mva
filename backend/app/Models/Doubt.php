<?php

namespace App\Models;

use App\Services\Learning\DoubtRouting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Doubt extends Model
{
    protected $fillable = ['student_id', 'source', 'photo_path', 'photo_text', 'via', 'content_item_id', 'scene_index', 'subject', 'teacher', 'question', 'answer', 'confidence', 'kind', 'show', 'status', 'flag_reason', 'helpful', 'expert_answer', 'expert_id', 'expert_at', 'answered_by_role'];

    protected function casts(): array
    {
        return ['show' => 'array', 'helpful' => 'boolean', 'confidence' => 'float', 'expert_at' => 'datetime', 'lecturer_until' => 'datetime'];
    }

    /** Sprint 20D: a doubt that becomes "flagged" goes to the student's own lecturer first. */
    protected static function booted(): void
    {
        static::saving(function (Doubt $d) {
            if ($d->isDirty('status') && $d->status === 'flagged') {
                app(DoubtRouting::class)->route($d);
            }
        });
    }

    /** Doubts for MVA's experts: no lecturer, or the lecturer's 24 hours have passed. */
    public function scopeExpertQueue(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('lecturer_id')->orWhere('lecturer_until', '<=', now()));
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function expert(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expert_id');
    }

    /** With the student's lecturer (not yet passed on to MVA's experts). */
    public function withLecturer(): bool
    {
        return $this->lecturer_id !== null && $this->lecturer_until?->isFuture();
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id');
    }

    /** What the student sees. */
    public function toApi(): array
    {
        return [
            'id' => $this->id, 'source' => $this->source ?? 'lesson', 'via' => $this->via ?? 'text', 'subject' => $this->subject,
            'photo' => $this->photo_path !== null, 'photo_text' => $this->photo_text, 'lesson_id' => $this->content_item_id, 'scene_index' => $this->scene_index, 'teacher' => $this->teacher,
            'question' => $this->question, 'answer' => $this->answer, 'ai' => true, 'kind' => $this->kind, 'show' => $this->show,
            'checking' => $this->status === 'flagged', 'helpful' => $this->helpful,
            'expert_answer' => $this->expert_answer, 'expert_at' => $this->expert_at?->toIso8601String(),
            // Sprint 20D: who answered (the student's own lecturer is named) and where a waiting doubt is.
            'answered_by' => $this->expert_answer ? ($this->answered_by_role === 'lecturer'
                ? ['role' => 'lecturer', 'name' => ($this->relationLoaded('expert') ? $this->expert : User::query()->find($this->expert_id, ['id', 'name']))?->name]
                : ['role' => 'expert', 'name' => null]) : null,
            'with' => $this->status === 'flagged' ? ($this->withLecturer() ? 'lecturer' : 'expert') : null,
            'asked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
