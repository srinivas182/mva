<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 23B: sessions run by the college's own staff — common sessions for a batch, one-on-ones,
 * and optional live doubt sessions on the lecturer's own Meet or Zoom link — with the doubts
 * students send before, so each is answered and kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('college_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lecturer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete(); // one-on-one
            $table->string('kind', 12); // common, one_on_one, live_doubts
            $table->string('title', 120);
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('minutes')->default(45);
            $table->string('place', 120)->nullable(); // a room in college
            $table->string('link', 255)->nullable(); // the lecturer's own Meet, Zoom or Teams link
            $table->json('focus')->nullable(); // weak chapters and traps when it was planned
            $table->string('status', 10)->default('scheduled'); // scheduled, done, cancelled
            $table->text('notes')->nullable(); // the lecturer's notes after
            $table->boolean('reminded')->default(false);
            $table->timestamps();
            $table->index(['batch_id', 'starts_at']);
        });
        Schema::create('session_doubts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('college_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('text', 500);
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_doubts');
        Schema::dropIfExists('college_sessions');
    }
};
