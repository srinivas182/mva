<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 23F: one student on a shared tablet, with their own 4-digit PIN (stored hashed). */
class SharedDeviceMember extends Model
{
    protected $fillable = ['shared_device_id', 'student_id', 'pin_hash', 'failed', 'locked_until', 'last_used_at'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['locked_until' => 'datetime', 'last_used_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(SharedDevice::class, 'shared_device_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
