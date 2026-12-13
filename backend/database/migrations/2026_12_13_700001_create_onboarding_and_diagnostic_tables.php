<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 3C: what the student is preparing for and how they like to study, and the adaptive
 * diagnostic that gives each chapter a starting state (no score or rank is ever shown).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('exam_choice', 8); // neet, jee, both
            $table->string('class_level', 10); // class_11, class_12, repeater
            $table->unsignedSmallInteger('exam_year');
            $table->unsignedSmallInteger('daily_minutes');
            $table->string('tip_morning', 5); // HH:MM, India time
            $table->string('tip_night', 5);
            $table->string('quiet_start', 5);
            $table->string('quiet_end', 5);
            $table->boolean('notifications_ok')->default(false);
            $table->timestamp('onboarded_at');
            $table->timestamps();
        });

        Schema::create('diagnostics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('track', 8); // neet, jee
            $table->foreignId('exam_id')->constrained();
            $table->string('status', 12)->default('in_progress'); // in_progress, completed
            $table->json('plan'); // [{subject_id, name, total}]
            $table->unsignedBigInteger('current_question_id')->nullable(); // the question on screen (stable across pauses)
            $table->unsignedInteger('seconds_used')->default(0);
            $table->json('result')->nullable(); // the starting map
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'track']);
        });

        Schema::create('diagnostic_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diagnostic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('unit_id');
            $table->unsignedTinyInteger('level');
            $table->json('answer')->nullable();
            $table->boolean('skipped')->default(false);
            $table->boolean('correct');
            $table->unsignedSmallInteger('seconds')->default(0);
            $table->timestamps();
            $table->unique(['diagnostic_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnostic_answers');
        Schema::dropIfExists('diagnostics');
        Schema::dropIfExists('student_profiles');
    }
};
