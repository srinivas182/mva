<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 9C: one seat: a code a student redeems once; given to a phone number or printed. */
class Seat extends Model
{
    protected $fillable = ['seat_order_id', 'sponsorship_id', 'partner_id', 'batch_id', 'code', 'status', 'phone', 'label', 'assigned_at', 'printed_at', 'student_id', 'used_at'];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'printed_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SeatOrder::class, 'seat_order_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
