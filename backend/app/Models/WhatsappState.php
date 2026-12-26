<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 23A: what a student's next WhatsApp reply answers, and their free reply window. */
class WhatsappState extends Model
{
    protected $fillable = ['student_id', 'pending_kind', 'pending_id', 'practice_day', 'last_inbound_at'];

    protected function casts(): array
    {
        return ['practice_day' => 'date', 'last_inbound_at' => 'datetime'];
    }
}
