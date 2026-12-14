<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 9D: what one partner is paid in a payout run (commission, GST on top if registered, less TDS). */
class PayoutItem extends Model
{
    protected $fillable = ['payout_run_id', 'partner_id', 'commission_paise', 'gst_paise', 'tds_paise', 'tds_pct', 'net_paise', 'status', 'hold_reason',
        'partner_invoice_no', 'reference', 'razorpayx_payout_id', 'paid_at'];

    protected function casts(): array
    {
        return ['tds_pct' => 'float', 'paid_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayoutRun::class, 'payout_run_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
