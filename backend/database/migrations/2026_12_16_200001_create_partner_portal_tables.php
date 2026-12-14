<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9B: the partner portal. Partner people sign in as users linked to a partner (owner or
 * staff); schools apply on the website; partner terms are accepted per version; students choose
 * whether to share their effort (never marks, ranks or wellbeing) with the partner that sent them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });
        Schema::table('partners', function (Blueprint $t) {
            $t->string('city', 80)->nullable()->after('state');
            $t->string('terms_version', 20)->nullable();
            $t->timestamp('terms_accepted_at')->nullable();
            $t->string('terms_accepted_ip', 45)->nullable();
            $t->foreignId('terms_accepted_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('partner_applications', function (Blueprint $t) {
            $t->id();
            $t->string('organisation', 160);
            $t->string('kind', 20);
            $t->string('contact_name', 120);
            $t->string('phone', 16);
            $t->string('email', 160);
            $t->string('state', 40);
            $t->string('city', 80);
            $t->unsignedInteger('students')->nullable(); // how many students they reach, roughly
            $t->string('message', 1000)->nullable();
            $t->string('status', 12)->default('new')->index(); // new, approved, declined
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('decline_note', 300)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });
        Schema::create('partner_shares', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->string('status', 16); // on, off, waiting_parent, parent_declined
            $t->timestamp('parent_answered_at')->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'partner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_shares');
        Schema::dropIfExists('partner_applications');
        Schema::table('partners', function (Blueprint $t) {
            $t->dropConstrainedForeignId('terms_accepted_by');
            $t->dropColumn(['city', 'terms_version', 'terms_accepted_at', 'terms_accepted_ip']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('partner_id'));
    }
};
