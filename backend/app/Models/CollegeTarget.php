<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollegeTarget extends Model
{
    protected $fillable = ['exam_id', 'name', 'category', 'closing_score', 'year', 'source_url', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
