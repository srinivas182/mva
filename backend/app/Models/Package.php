<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something a student can buy: one exam or both, monthly (auto-renewing) or for 6 or 12 months at once. */
class Package extends Model
{
    public const BILLING = ['monthly' => 'Monthly (UPI AutoPay or card)', 'one_time' => 'Pay once'];

    protected $fillable = ['slug', 'name', 'summary', 'exams', 'billing', 'months', 'price_inr', 'was_inr', 'active', 'placeholder', 'sort', 'razorpay_plan_id', 'razorpay_plan_price'];

    protected function casts(): array
    {
        return ['exams' => 'array', 'active' => 'boolean', 'placeholder' => 'boolean'];
    }

    public function perMonth(): float
    {
        return round($this->price_inr / max(1, $this->months), 2);
    }

    /** What students see. Prices always include GST. */
    public function toApi(): array
    {
        return [
            'id' => $this->id, 'slug' => $this->slug, 'name' => $this->name, 'summary' => $this->summary, 'exams' => $this->exams,
            'billing' => $this->billing, 'months' => $this->months, 'price' => $this->price_inr, 'was' => $this->was_inr,
            'per_month' => (int) round($this->perMonth()),
        ];
    }
}
