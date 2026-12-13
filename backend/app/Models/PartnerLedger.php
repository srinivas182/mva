<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerLedger extends Model
{
    protected $table = 'partner_ledger';

    protected $fillable = ['partner_id', 'kind', 'amount_paise', 'payment_id', 'available_at', 'reference', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['available_at' => 'datetime'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
