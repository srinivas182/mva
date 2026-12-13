<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 4A: the student's daily plan. One row per task on a day (lesson, practice, revise).
 * Missed tasks are moved forward (moved_from keeps the first planned day), never marked failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('kind', 10); // lesson, practice, revise
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 60);
            $table->string('title');
            $table->json('tracks'); // ["neet"], ["jee"] or both when the chapter is shared
            $table->unsignedSmallInteger('minutes');
            $table->unsignedTinyInteger('level')->nullable(); // practice starts here and rises with right answers
            $table->string('status', 10)->default('planned'); // planned, done
            $table->date('moved_from')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'day']);
            $table->unique(['student_id', 'unit_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_tasks');
    }
};
