<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An adult partner (school, coaching centre, teacher, NGO) paid a commission on students they bring. */
class Partner extends Model
{
    public const KINDS = ['school' => 'School or college', 'coaching_centre' => 'Coaching centre', 'teacher' => 'Teacher', 'ngo' => 'NGO or trust', 'other' => 'Other'];

    protected $fillable = ['name', 'kind', 'contact_name', 'phone', 'email', 'state', 'city', 'payout', 'commission_pct', 'commission_months', 'active',
        'terms_version', 'terms_accepted_at', 'terms_accepted_ip', 'terms_accepted_by'];

    protected $hidden = ['payout'];

    protected function casts(): array
    {
        return ['payout' => 'encrypted:array', 'commission_pct' => 'float', 'active' => 'boolean', 'terms_accepted_at' => 'datetime'];
    }

    public function code(): HasOne
    {
        return $this->hasOne(ReferralCode::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(PartnerLedger::class);
    }
}
