<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Doubt extends Model
{
    protected $fillable = ['student_id', 'source', 'photo_path', 'photo_text', 'via', 'content_item_id', 'scene_index', 'subject', 'teacher', 'question', 'answer', 'confidence', 'kind', 'show', 'status', 'flag_reason', 'helpful', 'expert_answer', 'expert_id', 'expert_at'];

    protected function casts(): array
    {
        return ['show' => 'array', 'helpful' => 'boolean', 'confidence' => 'float', 'expert_at' => 'datetime'];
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
            'asked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
