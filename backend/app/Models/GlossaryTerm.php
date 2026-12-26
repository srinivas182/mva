<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/** Sprint 19D: an English–Kannada science word for a chapter. Students see approved terms only. */
class GlossaryTerm extends Model
{
    protected $fillable = ['unit_id', 'term_en', 'term_kn', 'meaning_en', 'meaning_kn', 'example', 'status', 'source', 'approved_by'];

    /** Sprint 24B: the app's tap-to-see list is cached; any change refreshes it. */
    protected static function booted(): void
    {
        $forget = fn () => Cache::forget('glossary.terms.v1');
        static::saved($forget);
        static::deleted($forget);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
