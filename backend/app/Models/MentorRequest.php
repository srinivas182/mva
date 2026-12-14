<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10F: a student asks for an MVA mentor. */
class MentorRequest extends Model
{
    protected $fillable = ['student_id', 'status', 'handled_by'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
