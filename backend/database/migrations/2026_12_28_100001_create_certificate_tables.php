<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22A: certificates ready early. The student's answers to a few questions, the status of
 * each certificate (never its number or RD number), the reminders sent, and the parent's language.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->json('admission_profile')->nullable()->after('first_ten');
        });
        Schema::create('student_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('item', 32);
            $table->string('status', 12)->default('not_started'); // not_started, applied, ready, not_needed
            $table->date('applied_on')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'item']);
        });
        Schema::create('certificate_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('period', 10); // 2026-07 (monthly) or 2027-W17 (weekly)
            $table->string('audience', 8); // student, parent
            $table->string('status', 12);
            $table->timestamps();
            $table->unique(['student_id', 'period', 'audience']);
        });
        Schema::table('parent_contacts', function (Blueprint $table) {
            $table->string('language', 5)->default('kn')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('parent_contacts', fn (Blueprint $table) => $table->dropColumn('language'));
        Schema::dropIfExists('certificate_reminders');
        Schema::dropIfExists('student_certificates');
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropColumn('admission_profile'));
    }
};
