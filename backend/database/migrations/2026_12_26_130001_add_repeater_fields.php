<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 19E: repeaters may share last year's score (private to them) to see how far they have come. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('last_score')->nullable()->after('daily_goal');
            $table->unsignedSmallInteger('last_score_year')->nullable()->after('last_score');
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->dropColumn(['last_score', 'last_score_year']);
        });
    }
};
