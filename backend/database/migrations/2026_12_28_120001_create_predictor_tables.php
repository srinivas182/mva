<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22C: the college predictor. Closing ranks HQ imports from the official counselling files
 * (KEA, MCC, JoSAA), and marks-vs-rank tables from NTA results for the before-results estimate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closing_ranks', function (Blueprint $table) {
            $table->id();
            $table->string('counselling', 8); // kea, mcc, josaa
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('round')->default(1);
            $table->string('institute', 160);
            $table->string('course', 120);
            $table->string('quota', 24)->default('AI');
            $table->string('category', 16);
            $table->string('gender', 16)->default('neutral'); // neutral, female
            $table->unsignedInteger('opening_rank')->nullable();
            $table->unsignedInteger('closing_rank');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['counselling', 'year', 'category']);
        });
        Schema::create('score_ranks', function (Blueprint $table) {
            $table->id();
            $table->string('exam', 16); // neet, jee-main
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('marks');
            $table->unsignedInteger('rank');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['exam', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_ranks');
        Schema::dropIfExists('closing_ranks');
    }
};
