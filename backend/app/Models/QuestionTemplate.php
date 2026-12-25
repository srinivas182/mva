<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 16A: a parametric template; its variants are questions with template_id set. */
class QuestionTemplate extends Model
{
    protected $fillable = ['topic_id', 'pattern_id', 'source_question_id', 'level', 'answer_type', 'body', 'status', 'origin', 'created_by', 'approved_by', 'approved_at', 'variants'];

    protected function casts(): array
    {
        return ['body' => 'array', 'approved_at' => 'datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function pattern(): BelongsTo
    {
        return $this->belongsTo(Pattern::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'source_question_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'template_id');
    }
}
