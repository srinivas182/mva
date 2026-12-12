<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Topics from different exams that teach the same thing. The topic pack (notes, lesson,
 * flashcards …) belongs to the group so it is made once; questions stay per exam topic.
 */
class TopicGroup extends Model
{
    protected $fillable = ['subject', 'title'];

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class);
    }

    public function contentItems(): HasMany
    {
        return $this->hasMany(ContentItem::class);
    }
}
