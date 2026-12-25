<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemStat extends Model
{
    protected $fillable = ['question_id', 'answers', 'p_right', 'discrimination', 'median_seconds', 'options', 'suggested_level', 'flags'];

    protected function casts(): array
    {
        return ['options' => 'array', 'flags' => 'array', 'p_right' => 'float', 'discrimination' => 'float'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
