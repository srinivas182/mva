<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 28B: feedback pinned to a topic asset, AI redrafts waiting for a person's decision, and
 * "needs update" marks on assets that depend on something that changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('asset', 30);
            $table->nullableMorphs('target'); // a question, a scene … when the feedback is about one of many
            $table->string('anchor', 200)->nullable(); // "Scene 3", "card 2", "option B", "branch Lens formula"
            $table->text('text');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->string('status', 12)->default('open')->index(); // open, resolved, dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['topic_id', 'asset', 'status']);
        });

        Schema::create('studio_redrafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('asset', 30);
            $table->morphs('target');
            $table->unsignedInteger('from_version');
            $table->json('current');
            $table->json('proposed');
            $table->text('summary')->nullable();
            $table->json('feedback_ids')->nullable();
            $table->json('report_ids')->nullable();
            $table->string('status', 12)->default('pending')->index(); // pending, accepted, discarded
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('studio_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('asset', 30);
            $table->string('because', 30); // the asset that changed
            $table->timestamp('created_at')->useCurrent();
            $table->index(['topic_id', 'asset']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_updates');
        Schema::dropIfExists('studio_redrafts');
        Schema::dropIfExists('studio_feedback');
    }
};
