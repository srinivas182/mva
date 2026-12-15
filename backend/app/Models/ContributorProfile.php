<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 13: how a contributor is credited, and whether HQ has paused their uploads. */
class ContributorProfile extends Model
{
    protected $fillable = ['user_id', 'credit_name', 'public_credit', 'paused', 'paused_reason'];

    protected function casts(): array
    {
        return ['public_credit' => 'boolean', 'paused' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function for(User $user): self
    {
        return self::query()->firstOrCreate(['user_id' => $user->id], ['credit_name' => $user->name]);
    }
}
