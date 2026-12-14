<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 10D: the group's weekly 10-question challenge. */
class GroupChallenge extends Model
{
    protected $fillable = ['study_group_id', 'week_of', 'level', 'question_ids'];

    protected function casts(): array
    {
        return ['week_of' => 'date', 'question_ids' => 'array'];
    }

    public function answers(): HasMany
    {
        return $this->hasMany(GroupChallengeAnswer::class);
    }
}
