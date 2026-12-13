<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A friend (or a partner's student) who joined with a code. */
class Referral extends Model
{
    protected $fillable = ['referral_code_id', 'student_id', 'status', 'first_payment_id', 'converted_at', 'rewarded_at', 'reward', 'void_reason'];

    protected function casts(): array
    {
        return ['reward' => 'array', 'converted_at' => 'datetime', 'rewarded_at' => 'datetime'];
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(ReferralCode::class, 'referral_code_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function firstPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'first_payment_id');
    }
}
