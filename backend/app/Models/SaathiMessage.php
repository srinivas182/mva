<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 12B: one message in a student's private conversation with Saathi (AI). */
class SaathiMessage extends Model
{
    protected $fillable = ['student_id', 'role', 'text', 'risk', 'tool', 'flagged'];

    protected function casts(): array
    {
        return ['text' => 'encrypted', 'flagged' => 'boolean'];
    }
}
