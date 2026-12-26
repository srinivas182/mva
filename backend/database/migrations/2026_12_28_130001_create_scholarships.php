<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22D: the scholarship finder. Government (and HQ-added) scholarships with simple rules,
 * the student's own marks on them (applied, not for me), and deadline reminders sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scholarships', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('provider', 120);
            $table->string('link', 255);
            $table->text('who');
            $table->string('amount', 255)->nullable();
            $table->text('documents')->nullable();
            $table->json('rules')->nullable(); // states, categories, income (bands allowed), tracks; check: what we cannot tell
            $table->date('deadline')->nullable();
            $table->boolean('verified')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('student_scholarships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12); // applied, not_for_me
            $table->timestamps();
            $table->unique(['student_id', 'scholarship_id']);
        });
        Schema::create('scholarship_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8); // d14, d3
            $table->date('deadline');
            $table->string('status', 12);
            $table->timestamps();
            $table->unique(['student_id', 'scholarship_id', 'kind', 'deadline'], 'scholarship_reminders_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scholarship_reminders');
        Schema::dropIfExists('student_scholarships');
        Schema::dropIfExists('scholarships');
    }
};
