<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22D: a scholarship deadline reminder sent (never twice for the same deadline). */
class ScholarshipReminder extends Model
{
    protected $fillable = ['student_id', 'scholarship_id', 'kind', 'deadline', 'status'];
}
