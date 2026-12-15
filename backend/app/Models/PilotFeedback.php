<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 15C. */
class PilotFeedback extends Model
{
    protected $table = 'pilot_feedback';

    protected $fillable = ['pilot_id', 'role', 'respondent', 'scores', 'comment'];

    protected function casts(): array
    {
        return ['scores' => 'array'];
    }

    public function pilot(): BelongsTo
    {
        return $this->belongsTo(Pilot::class);
    }
}
