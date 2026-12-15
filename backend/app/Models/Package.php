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
            'saves' => $this->bundleSaving(),
        ];
    }

    /** Sprint 11D: what the NEET + JEE bundle saves against buying both courses for the same length. */
    public function bundleSaving(): ?int
    {
        if (count((array) $this->exams) < 2) {
            return null;
        }
        $singles = self::query()->where('billing', $this->billing)->where('months', $this->months)->get()
            ->filter(fn (self $p) => count((array) $p->exams) === 1)->groupBy(fn (self $p) => $p->exams[0])->map(fn ($g) => (int) $g->min('price_inr'));
        $sum = collect((array) $this->exams)->sum(fn ($e) => $singles[$e] ?? 0);

        return $singles->count() >= 2 && $sum > $this->price_inr ? $sum - $this->price_inr : null;
    }
}
