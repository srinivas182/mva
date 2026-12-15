<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 12D: one message in a chat session (encrypted; only the student and counsellors see it). */
class CounsellingMessage extends Model
{
    protected $fillable = ['counselling_session_id', 'from', 'text'];

    protected function casts(): array
    {
        return ['text' => 'encrypted'];
    }
}
