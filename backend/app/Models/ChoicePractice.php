<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22B: one go at the choice-filling practice. */
class ChoicePractice extends Model
{
    protected $fillable = ['student_id', 'order', 'got', 'result'];

    protected function casts(): array
    {
        return ['order' => 'array'];
    }
}
