<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamChecklistTick extends Model
{
    protected $fillable = ['student_id', 'exam_code', 'item'];
}
