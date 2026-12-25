<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 19A: a topic-pack item the student has done (notes read, formulas, traps, examiner card, tips). */
class PackProgress extends Model
{
    protected $table = 'pack_progress';

    public $timestamps = false;

    protected $fillable = ['student_id', 'topic_id', 'item', 'done_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }
}
