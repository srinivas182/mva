<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22E: the free MVA talent search (one paper for everyone, light proctoring) and the
 * scholarship seats it awards. No camera, no photo: only tab switches, timing and answer patterns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_searches', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->timestamp('opens_at');
            $table->timestamp('closes_at');
            $table->json('paper')->nullable(); // the same paper for every student, built when it opens
            $table->unsignedSmallInteger('seats')->default(0); // scholarship seats to award
            $table->unsignedSmallInteger('award_days')->default(365);
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sponsor', 160)->nullable(); // who funds the seats (shown to winners)
            $table->string('status', 12)->default('draft'); // draft, open, closed, awarded
            $table->timestamps();
        });
        Schema::create('talent_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('away_count')->default(0); // left the test screen
            $table->json('flags')->nullable(); // reasons HQ should look
            $table->boolean('cleared')->default(false); // HQ looked and cleared the flags
            $table->integer('score')->nullable();
            $table->integer('max_score')->nullable();
            $table->string('award', 12)->default('none'); // none, awarded
            $table->timestamp('awarded_at')->nullable();
            $table->timestamps();
            $table->unique(['talent_search_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_entries');
        Schema::dropIfExists('talent_searches');
    }
};
