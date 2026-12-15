<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 14A: a student waiting in a lab test before the lecturer presses Start. */
class BatchTestJoin extends Model
{
    protected $fillable = ['batch_test_id', 'student_id'];
}
