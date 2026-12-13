<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2D: copies of lesson videos on video hosts (Bunny Stream, VdoCipher), the field test
 * that compares them on real phones and networks, and Gate 1 judging.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_hostings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_video_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('remote_id')->nullable();
            $table->string('status', 20)->default('queued'); // queued, uploading, processing, ready, failed
            $table->unsignedInteger('source_version')->default(0);
            $table->json('meta')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['lesson_video_id', 'provider']);
        });

        Schema::create('playback_tests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('code', 40)->unique();
            $table->json('video_ids');
            $table->json('providers');
            $table->unsignedSmallInteger('watch_seconds')->default(60);
            $table->boolean('is_open')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('playback_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playback_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_video_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 20);
            $table->string('tester', 80);
            $table->string('place', 80)->nullable();
            $table->string('network', 20);
            $table->string('phone', 80)->nullable();
            $table->json('connection')->nullable();
            $table->unsignedInteger('startup_ms')->nullable();
            $table->unsignedSmallInteger('stalls')->default(0);
            $table->unsignedInteger('stall_ms')->default(0);
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->unsignedSmallInteger('avg_height')->nullable();
            $table->unsignedSmallInteger('min_height')->nullable();
            $table->boolean('failed')->default(false);
            $table->string('error', 300)->nullable();
            $table->boolean('readable')->nullable();
            $table->unsignedTinyInteger('smooth')->nullable();
            $table->string('comment', 500)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->timestamps();
            $table->index(['playback_test_id', 'provider']);
        });

        Schema::create('gate_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('gate', 20);
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('scores');
            $table->string('verdict', 10); // go, fix
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['gate', 'unit_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_reviews');
        Schema::dropIfExists('playback_sessions');
        Schema::dropIfExists('playback_tests');
        Schema::dropIfExists('video_hostings');
    }
};
