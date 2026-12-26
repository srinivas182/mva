<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22B: one counselling date (and fee note) for a guide's step in a year, entered by HQ. */
class AdmissionEvent extends Model
{
    protected $fillable = ['guide', 'step', 'year', 'starts_on', 'ends_on', 'note', 'source_url', 'verified'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'verified' => 'boolean', 'year' => 'integer'];
    }
}
