<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 12A: a student's private daily check-in. Owned by the student; never shown to anyone else unless they share it with their counsellor. */
class WellbeingCheckin extends Model
{
    protected $fillable = ['student_id', 'day', 'mood', 'energy', 'sleep', 'note', 'shared'];

    protected function casts(): array
    {
        return ['day' => 'date', 'note' => 'encrypted', 'shared' => 'boolean'];
    }
}
