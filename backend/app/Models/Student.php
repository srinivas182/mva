<?php

namespace App\Models;

use App\Services\Learning\DiagnosticEngine;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
        return ['last_seen_at' => 'datetime', 'expert_reviewer' => 'boolean', 'retention_notice_at' => 'datetime'];
    }

    public function devices(): HasMany
    {
        return $this->hasMany(StudentDevice::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function diagnostics(): HasMany
    {
        return $this->hasMany(Diagnostic::class);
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

    /** What the app should show next: consent → onboarding → diagnostic (one per track) → home. */
    public function nextStep(): string
    {
        if ($this->consent_state === 'parent_pending') {
            return 'parent_consent';
        }
        if ($this->consent_state !== 'granted') {
            return 'consent';
        }
        $profile = $this->profile;
        if (! $profile) {
            return 'onboarding';
        }
        $done = $this->diagnostics()->where('status', 'completed')->pluck('track')->all();
        // Sprint 8 (Gate 2): only send the student to a check that can be taken. A track whose check is
        // still being prepared waits; once it has questions, the next app start offers it.
        $engine = app(DiagnosticEngine::class);
        $pending = array_filter(array_diff($profile->tracks(), $done), fn (string $t) => $engine->ready($t));

        return $pending ? 'diagnostic' : 'home';
    }
}
