<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 23C: a badge a student earned for effort or mastery. */
class StudentBadge extends Model
{
    protected $fillable = ['student_id', 'badge', 'earned_at'];

    protected function casts(): array
    {
        return ['earned_at' => 'datetime'];
    }
}
