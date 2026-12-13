<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 4C: doubts asked to the AI teachers inside a lesson. Unsure or unhelpful answers go to a
 * subject expert. A message from a student in distress is "private": never queued for experts,
 * lecturers, partners or parents (wellbeing guardrail).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doubts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('scene_index')->nullable();
            $table->string('subject', 60);
            $table->string('teacher', 30);
            $table->text('question');
            $table->text('answer');
            $table->decimal('confidence', 3, 2)->default(0);
            $table->string('kind', 12)->default('study'); // study, off_topic, upset
            $table->json('show')->nullable();
            $table->string('status', 20)->default('answered')->index(); // answered, flagged, expert_answered, private
            $table->string('flag_reason', 20)->nullable(); // low_confidence, unhelpful
            $table->boolean('helpful')->nullable();
            $table->text('expert_answer')->nullable();
            $table->foreignId('expert_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expert_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doubts');
    }
};
