<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22B: a counselling calendar reminder sent to a student (never twice). */
class AdmissionReminder extends Model
{
    protected $fillable = ['student_id', 'admission_event_id', 'kind', 'status'];
}
