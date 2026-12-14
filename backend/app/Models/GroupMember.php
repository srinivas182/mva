<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10D: a student in a study group. */
class GroupMember extends Model
{
    protected $fillable = ['study_group_id', 'student_id', 'nickname', 'studying_until', 'left_at', 'hidden_at'];

    protected function casts(): array
    {
        return ['studying_until' => 'datetime', 'left_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
