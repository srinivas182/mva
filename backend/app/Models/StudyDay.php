<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 15B: one student's time on task for one India date. */
class StudyDay extends Model
{
    protected $fillable = ['student_id', 'day', 'lesson_seconds', 'practice_seconds', 'test_seconds', 'answers'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function minutes(): int
    {
        return intdiv($this->lesson_seconds + $this->practice_seconds + $this->test_seconds, 60);
    }
}
