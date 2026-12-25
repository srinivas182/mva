<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 20B: five exam-day rehearsals and the student's own first-10-minutes plan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rehearsals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->date('exam_date');
            $table->unsignedTinyInteger('number');
            $table->date('planned_on');
            $table->foreignId('test_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->json('debrief')->nullable();
            $table->timestamp('debriefed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'exam_id', 'exam_date', 'number']);
        });
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->json('first_ten')->nullable()->after('last_score_year');
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->dropColumn('first_ten');
        });
        Schema::dropIfExists('rehearsals');
    }
};
