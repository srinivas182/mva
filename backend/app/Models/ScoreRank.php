<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22C: one point on an exam's marks-vs-rank curve for a year (from NTA results). */
class ScoreRank extends Model
{
    protected $fillable = ['exam', 'year', 'marks', 'rank', 'is_demo'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'marks' => 'integer', 'rank' => 'integer', 'year' => 'integer'];
    }
}
