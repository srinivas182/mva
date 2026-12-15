<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 12C: a counsellor's private note. Only counsellors see notes; nothing goes back to the college, parents or sponsors. */
class CounsellorNote extends Model
{
    protected $fillable = ['student_id', 'counsellor_id', 'crisis_flag_id', 'session_id', 'text', 'follow_up_on'];

    protected function casts(): array
    {
        return ['text' => 'encrypted', 'follow_up_on' => 'date'];
    }

    public function counsellor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counsellor_id');
    }
}
