<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 23E: a student's request to an alumni mentor. */
class AlumniRequest extends Model
{
    protected $fillable = ['student_id', 'mentor_id', 'message', 'status'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
