<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8A: student referrals (free days, cashback, or both, as HQ chooses) and adult partners
 * (schools, coaching centres, teachers, NGOs) with a commission ledger checked against the margin floor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('kind', 20); // school, coaching_centre, teacher, ngo, other
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 16)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('state', 40)->nullable();
            $table->text('payout')->nullable(); // encrypted: PAN, UPI ID or bank account
            $table->decimal('commission_pct', 5, 2);
            $table->unsignedSmallInteger('commission_months')->default(12);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->foreignId('student_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete(); // the friend who joined
            $table->string('status', 16)->index(); // joined, converted, rewarded, void
            $table->foreignId('first_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->json('reward')->nullable(); // what the referrer got: days, cashback paise, how
            $table->string('void_reason', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('partner_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // earning, reversal, payout, tds
            $table->integer('amount_paise'); // earnings positive; reversals, payouts and TDS negative
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('available_at')->nullable(); // earnings count after the refund window
            $table->string('reference', 80)->nullable(); // bank UTR for a payout
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['partner_id', 'kind', 'payment_id']);
            $table->index(['partner_id', 'created_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedInteger('refunded_paise')->default(0)->after('amount_paise');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('reference', 40)->nullable()->after('kind'); // e.g. referral:12 for a cashback credit note
            $table->dropUnique(['financial_year', 'sequence']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['financial_year', 'kind', 'sequence']); // invoices and credit notes each run without gaps
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('refunded_paise'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('reference'));
        Schema::dropIfExists('partner_ledger');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_codes');
        Schema::dropIfExists('partners');
    }
};
