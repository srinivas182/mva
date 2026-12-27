<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\PortalRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'expert_subjects',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_mentor' => 'boolean',
            'password' => 'hashed',
            'role' => PortalRole::class,
            'expert_subjects' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'locked_until' => 'datetime', // Sprint 26A
        ];
    }

    public function isHqAdmin(): bool
    {
        return $this->role === PortalRole::HqAdmin;
    }

    public function isPartner(): bool
    {
        return (bool) $this->role?->isPartner() && $this->partner_id !== null;
    }

    public function isFaculty(): bool
    {
        return $this->role === PortalRole::Faculty && $this->partner_id !== null;
    }

    /** A mentor: a college's mentor, a lecturer who also mentors, or (Sprint 10F) one of MVA's own mentors. */
    public function isMentor(): bool
    {
        return $this->role === PortalRole::Mentor || ($this->role === PortalRole::Faculty && $this->is_mentor);
    }

    public function isPartnerOwner(): bool
    {
        return $this->role === PortalRole::PartnerOwner && $this->partner_id !== null;
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function isSubjectExpert(): bool
    {
        return $this->role === PortalRole::SubjectExpert;
    }

    /**
     * HQ admins review everything; subject experts review only their subjects
     * (matched by subject name, e.g. "Physics"), across every exam.
     */
    public function canReviewSubject(string $subject): bool
    {
        if ($this->isHqAdmin()) {
            return true;
        }

        return $this->isSubjectExpert()
            && in_array(mb_strtolower($subject), array_map('mb_strtolower', $this->expert_subjects ?? []), true);
    }

    /** Sprint 12C: a counsellor HQ has checked. */
    public function isCounsellor(): bool
    {
        return $this->role === PortalRole::Counsellor && (bool) $this->counsellorProfile?->verified_at;
    }

    public function counsellorProfile(): HasOne
    {
        return $this->hasOne(CounsellorProfile::class);
    }
}
