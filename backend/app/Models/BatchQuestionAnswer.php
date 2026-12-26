<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 23A: one student's answer to a question of the day (app or WhatsApp). */
class BatchQuestionAnswer extends Model
{
    protected $fillable = ['batch_question_id', 'student_id', 'answer', 'correct', 'channel'];

    protected function casts(): array
    {
        return ['answer' => 'array', 'correct' => 'boolean'];
    }
}
