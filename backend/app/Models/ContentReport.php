<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** "Report a problem" on a question, lesson scene, flashcard set, examiner card or 3D model. */
class ContentReport extends Model
{
    protected $fillable = ['student_id', 'reportable_type', 'reportable_id', 'detail', 'reason', 'note', 'status', 'resolved_by', 'resolved_at', 'seen_at'];

    protected function casts(): array
    {
        return ['detail' => 'array', 'resolved_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
