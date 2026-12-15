<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12A: the student's private daily check-in, lighter days, and the encouragement already
 * sent (so it is never repeated). Never shown to parents, lecturers, mentors, partners or sponsors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wellbeing_checkins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedTinyInteger('mood'); // 1 (very low) to 5 (great)
            $t->unsignedTinyInteger('energy'); // 1 low, 2 okay, 3 high
            $t->unsignedTinyInteger('sleep')->nullable(); // hours, roughly
            $t->text('note')->nullable(); // encrypted
            $t->boolean('shared')->default(false); // the student chose to share check-ins with their counsellor (Sprint 12C)
            $t->timestamps();
            $t->unique(['student_id', 'day']);
        });
        Schema::create('wellbeing_light_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->string('reason', 16); // low_checkin, day_down, asked
            $t->timestamps();
            $t->unique(['student_id', 'day']);
        });
        Schema::create('encouragements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16); // low_checkin, day_down, week_down, came_back
            $t->string('key', 24); // e.g. the day or week it is for
            $t->string('text', 300);
            $t->string('pushed', 10)->nullable();
            $t->timestamp('seen_at')->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'kind', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encouragements');
        Schema::dropIfExists('wellbeing_light_days');
        Schema::dropIfExists('wellbeing_checkins');
    }
};
