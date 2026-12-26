<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22C: the last rank admitted to a course at an institute, from an official counselling file. */
class ClosingRank extends Model
{
    protected $fillable = ['counselling', 'year', 'round', 'institute', 'course', 'quota', 'category', 'gender', 'opening_rank', 'closing_rank', 'is_demo'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'year' => 'integer', 'round' => 'integer', 'closing_rank' => 'integer', 'opening_rank' => 'integer'];
    }
}
