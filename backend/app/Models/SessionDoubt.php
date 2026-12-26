<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 23B: a doubt a student sent before a college session, and the lecturer's answer. */
class SessionDoubt extends Model
{
    protected $fillable = ['college_session_id', 'student_id', 'text', 'answer', 'answered_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }
}
