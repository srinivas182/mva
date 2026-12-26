<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 22E: a free MVA talent search: one paper for everyone, scholarship seats for the winners. */
class TalentSearch extends Model
{
    protected $fillable = ['title', 'exam_id', 'opens_at', 'closes_at', 'paper', 'seats', 'award_days', 'package_id', 'sponsor', 'status'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'paper' => 'array'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TalentEntry::class);
    }
}
