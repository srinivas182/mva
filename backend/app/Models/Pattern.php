<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of question the examiner can ask on a topic. Coverage is measured per pattern and level. */
class Pattern extends Model
{
    protected $fillable = [
        'topic_id', 'code', 'name', 'description', 'example_stem', 'seen_in_past_papers', 'past_frequency',
        'source', 'is_active',
    ];

    protected function casts(): array
    {
        return ['seen_in_past_papers' => 'boolean', 'is_active' => 'boolean'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function toAi(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'description' => (string) $this->description,
            'example_stem' => (string) $this->example_stem,
            'seen_in_past_papers' => $this->seen_in_past_papers,
        ];
    }
}
