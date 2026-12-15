<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 11B: a sponsor pays for every confirmed student of one college for an academic year. */
class Sponsorship extends Model
{
    protected $fillable = ['sponsor_id', 'college_id', 'college_request', 'package_id', 'academic_year', 'starts_on', 'ends_on', 'est_students', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'sponsor_id');
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'college_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(SeatOrder::class);
    }

    /** The last moment of the sponsorship: the end of its last day in India. */
    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->ends_on->toDateString(), 'Asia/Kolkata')->endOfDay();
    }

    /** Running for students today. */
    public function live(): bool
    {
        return $this->status === 'active' && $this->starts_on->lte(now()) && $this->endsAt()->gte(now());
    }
}
