<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One OTP sent to a mobile number. Only a keyed hash of the code is stored. */
class OtpChallenge extends Model
{
    protected $fillable = ['phone', 'purpose', 'code_hash', 'channel', 'sends', 'attempts', 'device_uid', 'ip', 'last_sent_at', 'expires_at', 'verified_at', 'consumed_at'];

    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime', 'expires_at' => 'datetime', 'verified_at' => 'datetime', 'consumed_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return ! $this->consumed_at && $this->expires_at->isFuture();
    }
}
