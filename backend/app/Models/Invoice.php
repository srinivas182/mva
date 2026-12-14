<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A GST tax invoice (or credit note for a refund), numbered per financial year and never changed after issue. */
class Invoice extends Model
{
    protected $fillable = ['number', 'financial_year', 'sequence', 'payment_id', 'student_id', 'seat_order_id', 'kind', 'reference', 'seller', 'buyer', 'description', 'sac', 'taxable_paise', 'cgst_paise', 'sgst_paise', 'igst_paise', 'total_paise', 'issued_at'];

    protected function casts(): array
    {
        return ['seller' => 'array', 'buyer' => 'array', 'issued_at' => 'datetime'];
    }

    public function seatOrder(): BelongsTo
    {
        return $this->belongsTo(SeatOrder::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'kind' => $this->kind, 'description' => $this->description,
            'total' => $this->total_paise / 100, 'issued_at' => $this->issued_at->toIso8601String(),
        ];
    }
}
