<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 19D: an English–Kannada science word for a chapter. Students see approved terms only. */
class GlossaryTerm extends Model
{
    protected $fillable = ['unit_id', 'term_en', 'term_kn', 'meaning_en', 'meaning_kn', 'example', 'status', 'source', 'approved_by'];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
