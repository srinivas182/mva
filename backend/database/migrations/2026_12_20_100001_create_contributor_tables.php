<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 13: contributors (partner college lecturers and MVA subject experts) send questions,
 * notes, past papers and 3D models. Each upload is split into items; each item gets an AI
 * quality report and HQ's decision, then flows into the bank automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contributor_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('credit_name', 120)->nullable(); // how credit is shown, e.g. "R. Lakshmi, Tumakuru"
            $t->boolean('public_credit')->default(false); // shown to students under the solution
            $t->boolean('paused')->default(false); // HQ stopped new uploads
            $t->string('paused_reason', 300)->nullable();
            $t->timestamps();
        });

        Schema::create('contributions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // questions, notes, past_paper, model
            $t->string('title', 160);
            $t->string('source', 12); // text, csv, pdf, docx, image, glb
            $t->string('file_path')->nullable();
            $t->string('key_path')->nullable(); // past papers: the official answer key
            $t->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->json('meta')->nullable(); // past paper year and session; model name, subject, made with AI; wanted cell
            $t->boolean('declared_own')->default(false);
            $t->string('status', 20)->default('processing'); // processing, ready, failed, submitted, done
            $t->string('error', 500)->nullable();
            $t->unsignedInteger('items_count')->default(0);
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('contribution_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contribution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // question, note, past_paper, model
            $t->unsignedSmallInteger('position')->default(0);
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pattern_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('level')->nullable();
            $t->json('payload'); // the contributor's draft, exactly as they sent and confirmed it
            $t->string('figure_path')->nullable();
            // draft (contributor checks it) → checking → in_review (waits for HQ) or live (live, HQ still to approve)
            // → approved / changes_requested / rejected
            $t->string('status', 20)->default('draft');
            $t->json('quality')->nullable();
            $t->boolean('quality_passed')->default(false);
            $t->boolean('fills_gap')->default(false);
            $t->string('hq_note', 1000)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->foreignId('question_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('content_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('model_asset_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('past_paper_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('honorarium', 10, 2)->default(0);
            $t->timestamp('honorarium_paid_at')->nullable();
            $t->string('honorarium_reference', 120)->nullable();
            $t->timestamps();
            $t->index(['status', 'fills_gap']);
            $t->index(['user_id', 'status']);
        });

        Schema::table('questions', function (Blueprint $t) {
            $t->foreignId('contributor_id')->nullable()->after('source')->constrained('users')->nullOnDelete();
            $t->string('figure_path')->nullable()->after('stem');
            $t->json('signals')->nullable(); // Sprint 13D: what answers say about the question
            $t->timestamp('signals_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('contributor_id');
            $t->dropColumn(['figure_path', 'signals', 'signals_at']);
        });
        Schema::dropIfExists('contribution_items');
        Schema::dropIfExists('contributions');
        Schema::dropIfExists('contributor_profiles');
    }
};
