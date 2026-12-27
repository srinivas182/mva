<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 26A: security events (with alerts), staff sign-in devices, and account locks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->string('type', 60)->index();
            $t->string('severity', 10)->default('info'); // info, warn, alert
            $t->string('ip', 45)->nullable()->index();
            $t->string('subject', 120)->nullable(); // masked phone or a staff email, never a code or password
            $t->json('detail')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
        Schema::create('staff_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('fingerprint', 64);
            $t->string('label', 120)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at');
            $t->unique(['user_id', 'fingerprint']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('locked_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('locked_until'));
        Schema::dropIfExists('staff_devices');
        Schema::dropIfExists('security_events');
    }
};
