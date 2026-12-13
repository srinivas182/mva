<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 9A: monthly autopay is off by default (Razorpay adds a subscription fee to every charge), so
 * short one-time plans take its place: a 1-month pass and 3 months, paid once, with a WhatsApp
 * reminder before they end. Starting prices only; HQ edits them in Payments and packages.
 */
return new class extends Migration
{
    private array $new = [
        'neet' => [['1-month', 1, 500], ['3-months', 3, 1400]],
        'jee' => [['1-month', 1, 500], ['3-months', 3, 1400]],
        'both' => [['1-month', 1, 800], ['3-months', 3, 2200]],
    ];

    public function up(): void
    {
        foreach ($this->new as $exam => $rows) {
            $six = DB::table('packages')->where('slug', "{$exam}-6-months")->first();
            if (! $six) {
                continue;
            }
            foreach ($rows as [$suffix, $months, $price]) {
                if (DB::table('packages')->where('slug', "{$exam}-{$suffix}")->exists()) {
                    continue;
                }
                $label = trim((string) preg_replace('/·.*$/u', '', (string) $six->name)); // the 6-month plan's own name
                DB::table('packages')->insert([
                    'slug' => "{$exam}-{$suffix}", 'name' => "{$label} · ".($months === 1 ? '1 month' : "{$months} months"),
                    'summary' => $months === 1 ? 'One month, paid once. Good for trying a plan or the last month before the exam.' : null,
                    'exams' => $six->exams, 'billing' => 'one_time', 'months' => $months, 'price_inr' => $price, 'was_inr' => null,
                    'active' => true, 'placeholder' => $six->placeholder, 'sort' => $six->sort, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        // Order inside each exam: 1, 3, 6, 12 months, then monthly autopay.
        $i = 0;
        foreach (['neet', 'jee', 'both'] as $exam) {
            foreach (['1-month', '3-months', '6-months', '12-months', 'monthly'] as $suffix) {
                DB::table('packages')->where('slug', "{$exam}-{$suffix}")->update(['sort' => $i++]);
            }
        }
    }

    public function down(): void
    {
        DB::table('packages')->whereIn('slug', ['neet-1-month', 'neet-3-months', 'jee-1-month', 'jee-3-months', 'both-1-month', 'both-3-months'])->delete();
    }
};
