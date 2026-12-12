<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official past papers and their questions, tagged to topics and patterns. Used to learn what
 * the examiner asks; never shown to students as MVA's own content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('past_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('session')->nullable();
            $table->string('source')->nullable();
            $table->string('paper_path');
            $table->string('key_path')->nullable();
            $table->string('status', 20)->default('uploaded')->index();
            $table->unsignedInteger('question_count')->default(0);
            $table->unsignedInteger('needs_review_count')->default(0);
            $table->unsignedInteger('tagged_count')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'year', 'session']);
        });

        Schema::create('past_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('past_paper_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->text('stem');
            $table->json('options')->nullable();
            $table->string('answer', 40)->nullable();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pattern_name')->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->string('concept')->nullable();
            $table->string('fingerprint', 64)->index();
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason')->nullable();
            $table->string('tagged_by', 20)->nullable();
            $table->timestamps();
            $table->unique(['past_paper_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('past_questions');
        Schema::dropIfExists('past_papers');
    }
};
