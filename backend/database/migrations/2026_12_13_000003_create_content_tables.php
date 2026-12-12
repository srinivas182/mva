<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generated content: question patterns per topic, topic-pack items (notes, flashcards, tips,
 * traps, examiner card, lesson script) per topic group, and questions per topic.
 * Every change is versioned and every review decision is recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('queued')->index();
            $table->string('provider')->nullable();
            $table->json('options')->nullable();
            $table->unsignedInteger('jobs_total')->default(0);
            $table->unsignedInteger('jobs_done')->default(0);
            $table->unsignedInteger('questions_created')->default(0);
            $table->unsignedInteger('items_created')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('patterns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('example_stem')->nullable();
            $table->boolean('seen_in_past_papers')->default(false);
            $table->unsignedInteger('past_frequency')->default(0);
            $table->string('source', 20)->default('ai');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['topic_id', 'code']);
        });

        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30)->index();
            $table->json('body');
            $table->string('status', 24)->default('in_review')->index();
            $table->unsignedInteger('version')->default(1);
            $table->json('checks')->nullable();
            $table->string('provider')->nullable();
            $table->foreignId('generation_run_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pattern_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('level')->index();
            $table->string('answer_type', 16)->default('single');
            $table->text('stem');
            $table->json('options')->nullable();
            $table->decimal('numerical_answer', 16, 6)->nullable();
            $table->decimal('tolerance', 16, 6)->nullable();
            $table->json('hints')->nullable();
            $table->json('solution_steps')->nullable();
            $table->string('concept')->nullable();
            $table->unsignedSmallInteger('estimated_seconds')->default(90);
            $table->string('fingerprint', 64)->index();
            $table->string('status', 24)->default('in_review')->index();
            $table->boolean('flagged')->default(false)->index();
            $table->json('checks')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('source', 20)->default('generated');
            $table->string('provider')->nullable();
            $table->foreignId('generation_run_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->morphs('versionable');
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['versionable_type', 'versionable_id', 'version']);
        });

        Schema::create('review_decisions', function (Blueprint $table) {
            $table->id();
            $table->morphs('reviewable');
            $table->unsignedInteger('version');
            $table->string('decision', 24);
            $table->text('comment')->nullable();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_decisions');
        Schema::dropIfExists('content_versions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('patterns');
        Schema::dropIfExists('generation_runs');
    }
};
