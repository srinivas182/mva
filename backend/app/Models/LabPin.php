<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 23F: a student's PIN for their college's lab computers (stored hashed). */
class LabPin extends Model
{
    protected $fillable = ['student_id', 'partner_id', 'pin_hash', 'failed', 'locked_until'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['locked_until' => 'datetime'];
    }
}
