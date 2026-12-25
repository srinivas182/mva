<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 17A: item analytics, lesson quality, expert learners and "Looks right".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('question_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedInteger('answers')->default(0);
            $t->decimal('p_right', 5, 3)->nullable();
            $t->decimal('discrimination', 5, 3)->nullable(); // right share of stronger students minus weaker students
            $t->unsignedInteger('median_seconds')->nullable();
            $t->json('options')->nullable(); // share of answers per option
            $t->unsignedTinyInteger('suggested_level')->nullable();
            $t->json('flags')->nullable();
            $t->timestamps();
        });
        Schema::create('lesson_quality', function (Blueprint $t) {
            $t->id();
            $t->foreignId('content_item_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedInteger('learners')->default(0);
            $t->decimal('completion', 5, 3)->nullable();
            $t->decimal('checkpoint_right', 5, 3)->nullable();
            $t->unsignedInteger('reports')->default(0);
            $t->unsignedTinyInteger('score')->nullable(); // 0–100
            $t->json('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('content_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->morphs('checkable');
            $t->json('detail')->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'checkable_type', 'checkable_id']);
        });
        Schema::table('students', function (Blueprint $t) {
            $t->boolean('expert_reviewer')->default(false); // uses the app to check content; never counted as a student
        });
        Schema::table('content_reports', function (Blueprint $t) {
            $t->boolean('expert')->default(false);
        });
        Schema::table('questions', function (Blueprint $t) {
            $t->unsignedTinyInteger('level_before')->nullable(); // set when calibration moved the level
        });
    }

    public function down(): void
    {
        Schema::table('questions', fn (Blueprint $t) => $t->dropColumn('level_before'));
        Schema::table('content_reports', fn (Blueprint $t) => $t->dropColumn('expert'));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('expert_reviewer'));
        Schema::dropIfExists('content_checks');
        Schema::dropIfExists('lesson_quality');
        Schema::dropIfExists('item_stats');
    }
};
