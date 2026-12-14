<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 10D: a student blocks another student in groups. */
class GroupBlock extends Model
{
    protected $fillable = ['student_id', 'blocked_id'];

    protected function casts(): array
    {
        return [];
    }
}
