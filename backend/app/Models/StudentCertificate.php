<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22A: where one certificate stands for a student. Never the certificate or RD number. */
class StudentCertificate extends Model
{
    protected $fillable = ['student_id', 'item', 'status', 'applied_on'];

    protected function casts(): array
    {
        return ['applied_on' => 'date'];
    }
}
