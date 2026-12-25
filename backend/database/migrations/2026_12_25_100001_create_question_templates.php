<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 16A: parametric question templates. A checked question becomes a template with
 * variables; each variant is a new question (same skill, new numbers) whose answer and wrong
 * options are worked out exactly by MVA's own calculator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pattern_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('source_question_id')->nullable()->constrained('questions')->nullOnDelete();
            $t->unsignedTinyInteger('level');
            $t->string('answer_type', 12); // single, numerical
            $t->json('body'); // stem, variables, constraints, answer, distractors, hints, solution, format
            $t->string('status', 12)->default('draft')->index(); // draft, approved, retired
            $t->string('origin', 12)->default('manual'); // manual, ai
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedInteger('variants')->default(0);
            $t->timestamps();
        });

        Schema::table('questions', function (Blueprint $t) {
            $t->foreignId('template_id')->nullable()->after('pattern_id')->constrained('question_templates')->nullOnDelete();
            $t->string('variant_key', 40)->nullable()->after('template_id');
            $t->unique(['template_id', 'variant_key']);
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $t) {
            $t->dropUnique(['template_id', 'variant_key']);
            $t->dropConstrainedForeignId('template_id');
            $t->dropColumn('variant_key');
        });
        Schema::dropIfExists('question_templates');
    }
};
