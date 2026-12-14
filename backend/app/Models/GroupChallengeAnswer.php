<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 10D: one member's answer in a group challenge (never shown with a name). */
class GroupChallengeAnswer extends Model
{
    protected $fillable = ['group_challenge_id', 'student_id', 'question_id', 'correct'];

    protected function casts(): array
    {
        return ['correct' => 'boolean'];
    }
}
