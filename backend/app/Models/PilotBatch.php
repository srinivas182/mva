<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 15C. */
class PilotBatch extends Model
{
    protected $table = 'pilot_batches';

    protected $fillable = ['pilot_id', 'batch_id', 'group'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function pilot(): BelongsTo
    {
        return $this->belongsTo(Pilot::class);
    }
}
