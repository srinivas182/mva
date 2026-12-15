<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Sprint 9C: seats a partner buys in bulk for its students. */
class SeatOrder extends Model
{
    protected $fillable = ['partner_id', 'sponsorship_id', 'package_id', 'seats', 'list_price_inr', 'discount_pct', 'amount_paise', 'status', 'method', 'buyer',
        'razorpay_link_id', 'razorpay_link_url', 'razorpay_payment_id', 'utr', 'paid_at', 'expires_at', 'created_by', 'confirmed_by'];

    protected function casts(): array
    {
        return ['buyer' => 'array', 'discount_pct' => 'float', 'paid_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function seatList(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('kind', 'invoice');
    }
}
