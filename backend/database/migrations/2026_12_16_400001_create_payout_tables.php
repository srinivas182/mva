<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9D: partner KYC (details stay encrypted in partners.payout; only the status is plain),
 * monthly payout runs with items per partner, TDS and GST worked out per item, and holds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $t) {
            $t->string('kyc_status', 12)->default('none'); // none, submitted, verified, rejected
            $t->string('kyc_method', 16)->nullable(); // penny_drop, document
            $t->string('kyc_note', 300)->nullable(); // what HQ or the bank check found
            $t->unsignedTinyInteger('kyc_name_match')->nullable(); // 0-100, bank name vs PAN name
            $t->string('kyc_document', 200)->nullable(); // cancelled cheque or bank letter (private disk)
            $t->string('kyc_validation_id', 40)->nullable(); // RazorpayX account validation
            $t->string('kyc_fund_account_id', 40)->nullable(); // RazorpayX fund account, used for payouts
            $t->timestamp('kyc_submitted_at')->nullable();
            $t->timestamp('kyc_verified_at')->nullable();
            $t->foreignId('kyc_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('payouts_held_at')->nullable(); // Sprint 9E misuse holds, or HQ by hand
            $t->string('payouts_hold_reason', 300)->nullable();
        });
        Schema::create('payout_runs', function (Blueprint $t) {
            $t->id();
            $t->string('month', 7)->unique(); // 2027-01
            $t->string('status', 12); // review, approved, paid
            $t->unsignedBigInteger('total_paise')->default(0); // what leaves the bank (net of TDS, incl. GST)
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('second_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('second_approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('payout_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payout_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('commission_paise'); // the available earnings paid out (taxable value)
            $t->unsignedInteger('gst_paise')->default(0); // 18% on top, for GST-registered partners
            $t->unsignedInteger('tds_paise')->default(0);
            $t->decimal('tds_pct', 5, 2)->default(0);
            $t->unsignedInteger('net_paise'); // commission + GST - TDS
            $t->string('status', 12); // pending, held, paid, failed
            $t->string('hold_reason', 300)->nullable();
            $t->string('partner_invoice_no', 40)->nullable(); // GST-registered partners' own invoice
            $t->string('reference', 80)->nullable(); // UTR, or the RazorpayX payout id
            $t->string('razorpayx_payout_id', 40)->nullable()->unique();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['payout_run_id', 'partner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_items');
        Schema::dropIfExists('payout_runs');
        Schema::table('partners', function (Blueprint $t) {
            $t->dropConstrainedForeignId('kyc_verified_by');
            $t->dropColumn(['kyc_status', 'kyc_method', 'kyc_note', 'kyc_name_match', 'kyc_document', 'kyc_validation_id', 'kyc_fund_account_id',
                'kyc_submitted_at', 'kyc_verified_at', 'payouts_held_at', 'payouts_hold_reason']);
        });
    }
};
