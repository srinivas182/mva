<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10C: a student in a mentor's caseload (ended_at set when handed over). */
class MentorAssignment extends Model
{
    protected $fillable = ['mentor_id', 'student_id', 'partner_id', 'assigned_by', 'ended_at'];

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
