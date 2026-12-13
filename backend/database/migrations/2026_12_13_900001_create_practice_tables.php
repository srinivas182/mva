<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5: practice.
 *
 * - practice_sessions: one sitting of practice on a chapter (or a mistake-fixing sitting). The
 *   level moves up with right answers (L1–L5); there is no score or rank.
 * - practice_attempts: every answer, with how sure the student was and how many hints they used.
 * - mistakes: the self-fixing notebook. A wrong answer comes back after 1, 3, 7 and 14 days until
 *   it is answered right twice in a row.
 * - flashcard_reviews: spaced repetition of approved flashcards (box 0–5, due date).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10)->default('practice'); // practice, revise, mistakes, offline
            $table->unsignedTinyInteger('level_start')->default(1);
            $table->unsignedTinyInteger('level')->default(1);
            $table->unsignedTinyInteger('level_best')->default(1);
            $table->unsignedSmallInteger('size');
            $table->json('queue')->nullable(); // fixed list of question ids (mistakes sittings)
            $table->unsignedBigInteger('current_question_id')->nullable();
            $table->string('status', 12)->default('active'); // active, completed
            $table->unsignedInteger('seconds')->default(0);
            $table->json('summary')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status']);
        });

        Schema::create('practice_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('level');
            $table->json('answer')->nullable();
            $table->boolean('correct')->default(false);
            $table->boolean('skipped')->default(false);
            $table->string('confidence', 8)->nullable(); // sure, think, guess (optional)
            $table->unsignedTinyInteger('hints_used')->default(0);
            $table->unsignedSmallInteger('seconds')->default(0);
            $table->string('cause', 12)->nullable(); // why it went wrong, chosen by the student
            $table->string('client_id', 40)->nullable(); // offline answers: de-duplicates a re-sent sync
            $table->timestamps();
            $table->index(['student_id', 'question_id']);
            $table->unique(['student_id', 'client_id']);
        });

        Schema::create('mistakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('practice_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cause', 12)->nullable();
            $table->boolean('sure_but_wrong')->default(false); // the student was sure: a misconception to fix first
            $table->json('wrong_answer')->nullable();
            $table->unsignedTinyInteger('stage')->default(0); // index into the return days
            $table->unsignedTinyInteger('right_in_a_row')->default(0);
            $table->date('due_on');
            $table->string('status', 8)->default('open'); // open, fixed
            $table->timestamp('fixed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'question_id']);
            $table->index(['student_id', 'status', 'due_on']);
        });

        Schema::create('flashcard_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('card');
            $table->unsignedTinyInteger('box')->default(0);
            $table->date('due_on');
            $table->unsignedSmallInteger('reviews')->default(0);
            $table->timestamps();
            $table->unique(['student_id', 'content_item_id', 'card']);
            $table->index(['student_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flashcard_reviews');
        Schema::dropIfExists('mistakes');
        Schema::dropIfExists('practice_attempts');
        Schema::dropIfExists('practice_sessions');
    }
};
