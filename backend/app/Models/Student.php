<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A learner, identified by mobile number. Signs in to the app with an OTP; never has a
 * password. Parents are not users: they confirm consent and get reports on WhatsApp.
 */
class Student extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['phone', 'name', 'birth_year', 'birth_month', 'status', 'consent_state', 'device_switch_allowance', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function devices(): HasMany
    {
        return $this->hasMany(StudentDevice::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /** Under 18 today. Only month and year of birth are stored (data minimisation); the month counts as not yet passed. */
    public function isMinor(): ?bool
    {
        if (! $this->birth_year || ! $this->birth_month) {
            return null;
        }
        $months = (now()->year - $this->birth_year) * 12 + (now()->month - $this->birth_month);

        return $months <= 18 * 12;
    }

    /** What the app should show next. Onboarding and diagnostic steps are added in 3C. */
    public function nextStep(): string
    {
        return match ($this->consent_state) {
            'granted' => 'home',
            'parent_pending' => 'parent_consent',
            default => 'consent',
        };
    }
}
