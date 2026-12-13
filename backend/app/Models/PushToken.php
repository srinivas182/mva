<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where to send app notifications for a student's phone (an Expo push token). */
class PushToken extends Model
{
    protected $fillable = ['student_id', 'token', 'platform', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
