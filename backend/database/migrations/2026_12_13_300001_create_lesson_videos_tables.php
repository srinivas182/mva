<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lesson videos (and short trap clips) built from approved scenes, with the segment plan used
 * to re-render only what changed, delivery outputs, costs and expert review notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('lesson');
            $table->unsignedSmallInteger('trap_index')->nullable();
            $table->string('title');
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('version')->default(0);
            $table->boolean('sample')->default(false);
            $table->json('settings')->nullable();
            $table->json('plan')->nullable();
            $table->json('output')->nullable();
            $table->json('costs')->nullable();
            $table->json('progress')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('built_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['content_item_id', 'kind', 'trap_index']);
        });

        Schema::create('video_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_video_id')->constrained()->cascadeOnDelete();
            $table->string('segment_key', 40)->nullable();
            $table->decimal('at_seconds', 8, 2)->default(0);
            $table->text('note');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_notes');
        Schema::dropIfExists('lesson_videos');
    }
};
