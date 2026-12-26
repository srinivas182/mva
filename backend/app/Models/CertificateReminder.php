<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22A: one certificates reminder sent to a student or their parent, so none repeats in a period. */
class CertificateReminder extends Model
{
    protected $fillable = ['student_id', 'period', 'audience', 'status'];
}
