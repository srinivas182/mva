<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One adaptive starting check for a track (NEET or JEE). */
class Diagnostic extends Model
{
    protected $fillable = ['student_id', 'track', 'exam_id', 'status', 'plan', 'current_question_id', 'seconds_used', 'result', 'completed_at'];

    protected function casts(): array
    {
        return ['plan' => 'array', 'result' => 'array', 'completed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(DiagnosticAnswer::class);
    }
}
