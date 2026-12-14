<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 9D: one month's partner payouts, reviewed and approved by HQ. */
class PayoutRun extends Model
{
    protected $fillable = ['month', 'status', 'total_paise', 'approved_by', 'approved_at', 'second_approved_by', 'second_approved_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'second_approved_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayoutItem::class);
    }
}
