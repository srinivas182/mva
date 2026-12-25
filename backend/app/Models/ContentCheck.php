<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Sprint 17A: an expert learner's "Looks right" on a question, lesson scene, flashcard or examiner card. */
class ContentCheck extends Model
{
    protected $fillable = ['student_id', 'checkable_type', 'checkable_id', 'detail'];

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }

    public function checkable(): MorphTo
    {
        return $this->morphTo();
    }
}
