<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 11B: a student the college has confirmed (from its list, or by approving a join request). */
class CollegeStudent extends Model
{
    protected $fillable = ['partner_id', 'student_id', 'name', 'class_level', 'phone', 'status', 'source', 'confirmed_by', 'confirmed_at', 'seat_id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }
}
