<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15B: time on task per student per day (lessons, practice, tests), the signal that
 * predicts learning gains, and early-warning alerts for mentors and lecturers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('day'); // India date
            $t->unsignedInteger('lesson_seconds')->default(0);
            $t->unsignedInteger('practice_seconds')->default(0);
            $t->unsignedInteger('test_seconds')->default(0);
            $t->unsignedSmallInteger('answers')->default(0);
            $t->timestamps();
            $t->unique(['student_id', 'day']);
            $t->index('day');
        });

        Schema::create('study_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 10); // quiet (no study for 4 days), halved (minutes fell by half)
            $t->date('day');
            $t->json('details')->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('resolution', 12)->nullable(); // checked_in, came_back
            $t->timestamps();
            $t->unique(['student_id', 'reason', 'day']);
            $t->index(['resolved_at', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_alerts');
        Schema::dropIfExists('study_days');
    }
};
