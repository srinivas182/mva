<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 12A: a warm message Gargi sent when a day or week went down (or the student came back), kept so it is never repeated. */
class Encouragement extends Model
{
    protected $fillable = ['student_id', 'kind', 'key', 'text', 'pushed', 'seen_at'];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime'];
    }
}
