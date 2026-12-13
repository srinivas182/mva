<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 7D: the parent WhatsApp bot. A parent who gave consent gets a Sunday summary of effort
 * (never wellbeing, never rank; marks only when the student shares them) and can reply PLAN, HELP,
 * STOP or START. Parents' own words are not stored: only which reply they chose.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 16)->index();
            $table->string('name', 80)->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable(); // opens WhatsApp's free 24-hour reply window
            $table->string('last_week', 10)->nullable(); // ISO week of the last summary, e.g. 2026-W51
            $table->timestamps();
            $table->unique(['student_id', 'phone']);
        });

        Schema::create('parent_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_contact_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3); // out, in
            $table->string('kind', 12); // weekly, plan, help, stop, start, other
            $table->json('data')->nullable(); // what a summary said (HQ can check it); never a parent's own words
            $table->string('status', 12)->default('sent'); // sent, failed, logged (no WhatsApp connected)
            $table->timestamps();
            $table->index(['parent_contact_id', 'created_at']);
        });

        Schema::table('student_profiles', function (Blueprint $table) {
            $table->boolean('share_marks')->default(false)->after('notifications_ok'); // the student chooses
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropColumn('share_marks'));
        Schema::dropIfExists('parent_messages');
        Schema::dropIfExists('parent_contacts');
    }
};
