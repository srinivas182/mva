<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 7C: packages, subscriptions (access), payments, GST invoices and access codes.
 * Prices are whole rupees including 18% GST; money paid is kept in paise as Razorpay reports it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 120);
            $table->string('summary', 300)->nullable();
            $table->json('exams'); // ["neet"], ["jee"] or ["neet","jee"]
            $table->string('billing', 12); // monthly (UPI AutoPay or card mandate) or one_time
            $table->unsignedSmallInteger('months')->default(1);
            $table->unsignedInteger('price_inr'); // including GST
            $table->unsignedInteger('was_inr')->nullable(); // struck-through price, if any
            $table->boolean('active')->default(true);
            $table->boolean('placeholder')->default(false); // shown as "price to be confirmed" in HQ
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('razorpay_plan_id')->nullable();
            $table->unsignedInteger('razorpay_plan_price')->nullable(); // the price that plan was made for
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 12); // trial, payment, code
            $table->string('status', 16)->index(); // pending, active, past_due, cancelled, ended
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable()->index();
            $table->boolean('renews')->default(false);
            $table->string('razorpay_subscription_id')->nullable()->unique();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('razorpay_order_id')->nullable()->index();
            $table->string('razorpay_payment_id')->nullable()->unique();
            $table->unsignedInteger('amount_paise');
            $table->string('status', 12)->index(); // created, paid, failed, refunded
            $table->string('method', 20)->nullable(); // upi, card, netbanking …
            $table->string('state', 40)->nullable(); // place of supply, chosen at checkout
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique(); // MVA/2026-27/000001
            $table->string('financial_year', 7);
            $table->unsignedInteger('sequence');
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12)->default('invoice'); // invoice, credit_note
            $table->json('seller'); // name, trade name, address, GSTIN, state as at issue
            $table->json('buyer'); // name, phone, state
            $table->string('description', 200);
            $table->string('sac', 8);
            $table->unsignedInteger('taxable_paise');
            $table->unsignedInteger('cgst_paise')->default(0);
            $table->unsignedInteger('sgst_paise')->default(0);
            $table->unsignedInteger('igst_paise')->default(0);
            $table->unsignedInteger('total_paise');
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->unique(['financial_year', 'sequence']);
        });

        Schema::create('access_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days');
            $table->unsignedInteger('max_uses')->default(1);
            $table->unsignedInteger('uses')->default(0);
            $table->string('batch', 80)->nullable(); // e.g. "Govt PU College, Chintamani"
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('code_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['access_code_id', 'student_id']);
        });

        Schema::table('student_profiles', function (Blueprint $table) {
            $table->string('state', 40)->nullable()->after('exam_year'); // for the GST place of supply
        });

        // Starting packages. Every price is a placeholder until the price review; HQ edits them.
        $now = now();
        $rows = [];
        $sort = 0;
        foreach ([['neet', 'NEET', ['neet'], 500, 2700, 4800], ['jee', 'JEE Main + Advanced', ['jee'], 500, 2700, 4800], ['both', 'NEET and JEE', ['neet', 'jee'], 800, 4300, 7700]] as [$slug, $name, $exams, $month, $six, $year]) {
            foreach ([['monthly', 1, $month, null], ['one_time', 6, $six, null], ['one_time', 12, $year, 'Best value: the whole year to the exam.']] as [$billing, $months, $price, $summary]) {
                $rows[] = [
                    'slug' => $slug.'-'.($billing === 'monthly' ? 'monthly' : $months.'-months'), 'name' => $name.($billing === 'monthly' ? ' · monthly' : " · {$months} months"),
                    'summary' => $summary, 'exams' => json_encode($exams), 'billing' => $billing, 'months' => $months, 'price_inr' => $price,
                    'active' => true, 'placeholder' => true, 'sort' => $sort++, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        DB::table('packages')->insert($rows);
    }

    public function down(): void
    {
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropColumn('state'));
        Schema::dropIfExists('code_redemptions');
        Schema::dropIfExists('access_codes');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('packages');
    }
};
