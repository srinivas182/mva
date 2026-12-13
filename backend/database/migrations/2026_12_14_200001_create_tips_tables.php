<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 7A: morning and night tips from Gargi, and app notifications.
 *
 * - tips: one morning and one night tip per student per day, built from the student's own plan,
 *   traps and mistakes. Kept as an in-app feed whether or not a notification was sent.
 * - push_tokens: the app's notification address on each phone (Expo push token).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('slot', 8); // morning, night
            $table->string('title');
            $table->json('lines');
            $table->json('data')->nullable(); // what the tip points to (task, chapter, mistake)
            $table->string('pushed', 12)->default('no'); // sent, quiet, off, no_token, failed, no
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'day', 'slot']);
        });

        Schema::create('push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('token', 200)->unique();
            $table->string('platform', 10);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_tokens');
        Schema::dropIfExists('tips');
    }
};
