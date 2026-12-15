<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LessonProgress extends Model
{
    protected $table = 'lesson_progress';

    protected $fillable = ['student_id', 'content_item_id', 'scene_index', 'seconds', 'try_level', 'try_right', 'try_wrong', 'offline', 'completed_at', 'client_ids'];

    protected function casts(): array
    {
        return ['offline' => 'boolean', 'completed_at' => 'datetime', 'client_ids' => 'array'];
    }
}
