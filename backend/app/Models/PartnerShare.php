<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 9B: a student's choice to share effort (study days, lessons finished) with their partner. */
class PartnerShare extends Model
{
    protected $fillable = ['student_id', 'partner_id', 'status', 'parent_answered_at'];

    protected function casts(): array
    {
        return ['parent_answered_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
