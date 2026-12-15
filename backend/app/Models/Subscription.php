<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A period of access: the free trial, a paid plan, or a code from a school or partner. */
class Subscription extends Model
{
    protected $fillable = ['student_id', 'package_id', 'sponsorship_id', 'source', 'status', 'starts_at', 'ends_at', 'renews', 'razorpay_subscription_id', 'cancelled_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'renews' => 'boolean'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
