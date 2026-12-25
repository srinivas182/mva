<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonQuality extends Model
{
    protected $table = 'lesson_quality';

    protected $fillable = ['content_item_id', 'learners', 'completion', 'checkpoint_right', 'reports', 'score', 'notes'];

    protected function casts(): array
    {
        return ['notes' => 'array', 'completion' => 'float', 'checkpoint_right' => 'float'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id');
    }
}
