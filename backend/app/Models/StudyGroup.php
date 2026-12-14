<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 10D: a study group (college, open or friends). */
class StudyGroup extends Model
{
    protected $fillable = ['kind', 'name', 'batch_id', 'exam_choice', 'exam_year', 'state', 'subject', 'code', 'owner_id', 'goal_kind', 'goal', 'active', 'chat_on'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'chat_on' => 'boolean'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
