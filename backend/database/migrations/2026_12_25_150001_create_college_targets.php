<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 17B: dream-college goals. HQ adds last year's official closing scores (with the official
 * source page); a student picks one, and readiness shows the distance in plain words.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('college_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $t->string('name', 160);           // e.g. "Govt MBBS, Karnataka state quota"
            $t->string('category', 40);        // e.g. General, OBC, SC, ST, EWS
            $t->unsignedSmallInteger('closing_score');
            $t->unsignedSmallInteger('year');
            $t->string('source_url', 500);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('student_profiles', function (Blueprint $t) {
            $t->foreignId('college_target_id')->nullable()->constrained('college_targets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('college_target_id');
        });
        Schema::dropIfExists('college_targets');
    }
};
