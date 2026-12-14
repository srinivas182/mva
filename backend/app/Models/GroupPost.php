<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 10D: an item in a group's feed: a preset message, a cheer, a shared question or flashcard (chat: Sprint 10F). */
class GroupPost extends Model
{
    protected $fillable = ['study_group_id', 'student_id', 'kind', 'preset', 'post_id', 'to_student_id', 'question_id', 'content_item_id', 'card', 'text', 'hidden_at'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function flashcards(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id');
    }

    public function cheers(): HasMany
    {
        return $this->hasMany(GroupPost::class, 'post_id');
    }
}
