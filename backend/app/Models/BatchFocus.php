<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 10B: a lecturer's focus chapter for a batch's week. */
class BatchFocus extends Model
{
    protected $table = 'batch_focuses';

    protected $fillable = ['batch_id', 'unit_id', 'week_of', 'students', 'set_by'];

    protected function casts(): array
    {
        return ['week_of' => 'date:Y-m-d'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
