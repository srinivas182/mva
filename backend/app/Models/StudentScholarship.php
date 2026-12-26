<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22D: a student's own mark on a scholarship (applied, or not for me). */
class StudentScholarship extends Model
{
    protected $fillable = ['student_id', 'scholarship_id', 'status'];
}
