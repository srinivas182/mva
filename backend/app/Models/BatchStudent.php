<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10A: a student's place in a batch; "active" only after they (and a parent, for under-18s) agree. */
class BatchStudent extends Model
{
    protected $fillable = ['batch_id', 'student_id', 'phone', 'status', 'joined_via', 'agreed_at', 'parent_answered_at', 'left_at', 'partner_id', 'college_id'];

    protected function casts(): array
    {
        return ['agreed_at' => 'datetime', 'parent_answered_at' => 'datetime', 'left_at' => 'datetime'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
