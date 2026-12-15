<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 13: one upload from a contributor (a question sheet, notes, a past paper or a 3D model). */
class Contribution extends Model
{
    public const KINDS = ['questions', 'notes', 'past_paper', 'model'];

    protected $fillable = [
        'user_id', 'kind', 'title', 'source', 'file_path', 'key_path', 'exam_id', 'unit_id', 'topic_id', 'meta',
        'declared_own', 'status', 'error', 'items_count',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array', 'declared_own' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContributionItem::class)->orderBy('position');
    }
}
