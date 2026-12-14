<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9C: seats a partner buys for its students (bulk, at a partner price), paid by bank transfer
 * against a proforma or through a Razorpay payment link, with a B2B GST invoice. Invoices may now
 * belong to a seat order instead of a student's payment (one invoice series either way).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->foreignId('package_id')->constrained();
            $t->unsignedInteger('seats');
            $t->unsignedInteger('list_price_inr'); // the package price per seat, incl. GST
            $t->decimal('discount_pct', 5, 2);
            $t->unsignedInteger('amount_paise'); // the total, incl. GST
            $t->string('status', 20)->index(); // awaiting_payment, paid, cancelled
            $t->string('method', 12); // bank, razorpay
            $t->json('buyer'); // legal name, GSTIN (optional), address, state, as given for the invoice
            $t->string('razorpay_link_id', 40)->nullable()->unique();
            $t->string('razorpay_link_url', 200)->nullable();
            $t->string('razorpay_payment_id', 40)->nullable();
            $t->string('utr', 40)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('expires_at')->nullable(); // unused seats lapse then
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('seats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seat_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20)->unique(); // SEAT-XXXX-XXXX
            $t->string('status', 12)->index(); // available, assigned, used, expired
            $t->string('phone', 16)->nullable()->index(); // given to this number
            $t->string('label', 80)->nullable(); // the partner's own note: a name or class
            $t->timestamp('assigned_at')->nullable();
            $t->timestamp('printed_at')->nullable();
            $t->foreignId('student_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('seat_order_id')->nullable()->after('student_id')->constrained()->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->change();
            $t->foreignId('student_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('seat_order_id'));
        Schema::dropIfExists('seats');
        Schema::dropIfExists('seat_orders');
    }
};
