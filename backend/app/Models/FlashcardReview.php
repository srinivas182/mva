<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where one flashcard sits in a student's spaced repetition (box 0–5) and when it is next due. */
class FlashcardReview extends Model
{
    protected $fillable = ['student_id', 'content_item_id', 'card', 'box', 'due_on', 'reviews'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d'];
    }
}
