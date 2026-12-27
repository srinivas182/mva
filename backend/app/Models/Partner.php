<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An adult partner (school, coaching centre, teacher, NGO) paid a commission on students they bring. */
class Partner extends Model
{
    public const KINDS = ['school' => 'School or college', 'coaching_centre' => 'Coaching centre', 'teacher' => 'Teacher', 'ngo' => 'NGO or trust',
        'sponsor' => 'Sponsor: company CSR, foundation or donor', 'other' => 'Other'];

    protected $fillable = ['name', 'kind', 'is_government', 'seeking_sponsor', 'college_code', 'strength', 'district', 'contact_name', 'phone', 'email', 'state', 'city', 'payout', 'commission_pct', 'commission_months', 'active',
        'terms_version', 'terms_accepted_at', 'terms_accepted_ip', 'terms_accepted_by',
        'kyc_status', 'kyc_method', 'kyc_note', 'kyc_name_match', 'kyc_document', 'kyc_validation_id', 'kyc_fund_account_id', 'kyc_submitted_at', 'kyc_verified_at', 'kyc_verified_by',
        'payouts_held_at', 'payouts_hold_reason', 'require_college_id', 'lab_code', 'payout_changed_at'];

    protected $hidden = ['payout'];

    protected function casts(): array
    {
        return ['is_government' => 'boolean', 'seeking_sponsor' => 'boolean', 'payout' => 'encrypted:array', 'commission_pct' => 'float', 'active' => 'boolean', 'terms_accepted_at' => 'datetime', 'kyc_submitted_at' => 'datetime', 'kyc_verified_at' => 'datetime', 'payouts_held_at' => 'datetime', 'payout_changed_at' => 'datetime'];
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

    /** Sprint 11: a sponsor (company CSR, foundation or donor) pays for students; it earns no commission. */
    public function isSponsor(): bool
    {
        return $this->kind === 'sponsor';
    }
}
