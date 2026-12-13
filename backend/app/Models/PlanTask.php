<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One task in a student's daily plan. */
class PlanTask extends Model
{
    protected $fillable = ['student_id', 'day', 'position', 'kind', 'unit_id', 'subject', 'title', 'tracks', 'minutes', 'level', 'status', 'moved_from', 'reason', 'done_at'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'moved_from' => 'date:Y-m-d', 'tracks' => 'array', 'done_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'unit_id' => $this->unit_id, 'subject' => $this->subject, 'title' => $this->title,
            'tracks' => $this->tracks, 'minutes' => $this->minutes, 'level' => $this->level, 'status' => $this->status,
            'moved_from' => $this->moved_from?->toDateString(), 'reason' => $this->reason,
        ];
    }
}
