<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 12B: a student who may be at risk, or asked for a call-back. Counsellors respond within the set time. */
class CrisisFlag extends Model
{
    protected $fillable = ['student_id', 'source', 'level', 'excerpt', 'status', 'counsellor_id', 'due_at', 'acknowledged_at', 'closed_at', 'outcome', 'parent_contacted_at', 'parent_reason'];

    protected function casts(): array
    {
        return ['excerpt' => 'encrypted:array', 'due_at' => 'datetime', 'acknowledged_at' => 'datetime', 'closed_at' => 'datetime', 'parent_contacted_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function counsellor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counsellor_id');
    }
}
