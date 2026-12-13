<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiagnosticAnswer extends Model
{
    protected $fillable = ['diagnostic_id', 'question_id', 'subject_id', 'unit_id', 'level', 'answer', 'skipped', 'correct', 'seconds'];

    protected function casts(): array
    {
        return ['answer' => 'array', 'skipped' => 'boolean', 'correct' => 'boolean'];
    }
}
