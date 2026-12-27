<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 26C: when a partner last changed bank, UPI or PAN details (payouts wait 48 hours after). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', fn (Blueprint $t) => $t->timestamp('payout_changed_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn('payout_changed_at'));
    }
};
