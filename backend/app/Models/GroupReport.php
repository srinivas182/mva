<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10D: a report on a member or an item, for HQ. */
class GroupReport extends Model
{
    protected $fillable = ['study_group_id', 'reporter_id', 'member_id', 'group_post_id', 'reason', 'status', 'handled_by'];

    protected function casts(): array
    {
        return [];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(GroupPost::class, 'group_post_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'member_id');
    }
}
