<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PastPaper extends Model
{
    protected $fillable = [
        'exam_id', 'year', 'session', 'source', 'paper_path', 'key_path', 'status', 'question_count',
        'needs_review_count', 'tagged_count', 'error', 'uploaded_by',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PastQuestion::class)->orderBy('number');
    }
}
