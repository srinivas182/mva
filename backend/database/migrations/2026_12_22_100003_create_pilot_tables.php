<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15C: the pilot kit. A pilot is a set of batches with dates and success criteria that
 * are locked when it starts; every student takes the same baseline check and, eight weeks on,
 * the same-blueprint endline check (different questions). Optional comparison batches from the
 * same colleges take the checks too. Students, parents and lecturers give short feedback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilots', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->foreignId('exam_id')->constrained();
            $t->string('status', 10)->default('draft'); // draft, running, ended
            $t->boolean('demo')->default(false); // Sprint 15D: a rehearsal with clearly marked demo students
            $t->date('starts_on')->nullable();
            $t->unsignedTinyInteger('weeks')->default(8);
            $t->unsignedTinyInteger('window_days')->default(14); // how long each check stays open
            $t->json('criteria');
            $t->json('papers')->nullable(); // baseline and endline papers, fixed at start
            $t->timestamp('locked_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('pilot_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pilot_id')->constrained()->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->string('group', 10); // pilot, comparison
            $t->timestamps();
            $t->unique(['pilot_id', 'batch_id']);
        });

        Schema::create('pilot_students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pilot_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('group', 10);
            $t->foreignId('baseline_attempt_id')->nullable()->constrained('test_attempts')->nullOnDelete();
            $t->foreignId('endline_attempt_id')->nullable()->constrained('test_attempts')->nullOnDelete();
            $t->timestamp('joined_at');
            $t->timestamps();
            $t->unique(['pilot_id', 'student_id']);
        });

        Schema::create('pilot_feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pilot_id')->constrained()->cascadeOnDelete();
            $t->string('role', 10); // student, parent, lecturer
            $t->string('respondent', 64); // student:ID, parent:STUDENT_ID, user:ID (one answer each)
            $t->json('scores'); // question key => 1..5
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['pilot_id', 'respondent']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pilot_feedback');
        Schema::dropIfExists('pilot_students');
        Schema::dropIfExists('pilot_batches');
        Schema::dropIfExists('pilots');
    }
};
