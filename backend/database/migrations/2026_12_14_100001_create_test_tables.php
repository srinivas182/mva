<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6: chapter tests, weekly tests and mocks in the real exam pattern.
 *
 * - test_attempts: one sitting of a test by a student, with the paper (sections and question
 *   ids) frozen at the start, the deadline, and the result and analysis once submitted.
 * - test_responses: one row per question: answer, marked for review, visited, seconds spent,
 *   and after submitting whether it was right and the marks it earned.
 * - plan_tasks: a weekly test is a plan task without a chapter; tasks a test adds say why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // chapter, weekly, mini_mock, mock
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->json('paper'); // sections → parts → question ids, marking, minutes
            $table->unsignedSmallInteger('minutes');
            $table->timestamp('started_at');
            $table->timestamp('deadline_at');
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('late')->default(false);
            $table->string('status', 12)->default('in_progress'); // in_progress, submitted
            $table->integer('score')->nullable();
            $table->unsignedInteger('max_score');
            $table->json('analysis')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status']);
        });

        Schema::create('test_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->json('answer')->nullable();
            $table->boolean('marked')->default(false);
            $table->boolean('visited')->default(false);
            $table->unsignedSmallInteger('seconds')->default(0);
            $table->boolean('correct')->nullable();
            $table->smallInteger('marks')->nullable();
            $table->timestamps();
            $table->unique(['test_attempt_id', 'question_id']);
        });

        Schema::table('plan_tasks', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->change();
            $table->string('reason')->nullable()->after('moved_from');
        });
    }

    public function down(): void
    {
        Schema::table('plan_tasks', fn (Blueprint $table) => $table->dropColumn('reason'));
        Schema::dropIfExists('test_responses');
        Schema::dropIfExists('test_attempts');
    }
};
