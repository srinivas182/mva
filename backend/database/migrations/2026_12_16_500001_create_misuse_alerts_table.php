<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 9E: misuse alerts about partners and codes (students are never cut off by them). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('misuse_alerts', function (Blueprint $t) {
            $t->id();
            $t->string('rule', 32)->index();
            $t->string('severity', 8); // high, medium, low
            $t->foreignId('partner_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('fingerprint', 120)->unique(); // one alert per rule, subject and period
            $t->string('summary', 300);
            $t->json('evidence');
            $t->string('status', 12)->default('open')->index(); // open, actioned, dismissed
            $t->boolean('auto_held')->default(false);
            $t->string('action', 30)->nullable(); // hold, pause_code, take_back_seats, dismiss
            $t->string('note', 300)->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });
        Schema::table('referral_codes', function (Blueprint $t) {
            $t->timestamp('paused_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('referral_codes', fn (Blueprint $t) => $t->dropColumn('paused_at'));
        Schema::dropIfExists('misuse_alerts');
    }
};
