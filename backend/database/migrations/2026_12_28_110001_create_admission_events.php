<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22B: counselling dates and fees entered by HQ each year with the official notice, the
 * calendar reminders sent to students, and choice-filling practice attempts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_events', function (Blueprint $table) {
            $table->id();
            $table->string('guide', 16);
            $table->string('step', 32);
            $table->unsignedSmallInteger('year');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('note', 255)->nullable(); // e.g. a fee
            $table->string('source_url', 255)->nullable();
            $table->boolean('verified')->default(false); // HQ checked it against the official notice
            $table->timestamps();
            $table->index(['guide', 'year']);
        });
        Schema::create('admission_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_event_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8); // opens, closes
            $table->string('status', 12);
            $table->timestamps();
            $table->unique(['student_id', 'admission_event_id', 'kind'], 'admission_reminders_unique');
        });
        Schema::create('choice_practices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->json('order');
            $table->string('got', 8)->nullable();
            $table->string('result', 16); // best, lower, unaffordable, none
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('choice_practices');
        Schema::dropIfExists('admission_reminders');
        Schema::dropIfExists('admission_events');
    }
};
