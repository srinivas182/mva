<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 19D:
 * - ncert_refs: where in NCERT a question or past question comes from (book, chapter, page, lines).
 *   References only: NCERT text is never stored. Suggested by AI, approved by a reviewer.
 * - glossary_terms: English–Kannada science words per chapter, AI-drafted and expert-approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncert_refs', function (Blueprint $table) {
            $table->id();
            $table->morphs('linkable'); // Question or PastQuestion
            $table->string('book', 8);
            $table->unsignedTinyInteger('chapter');
            $table->unsignedSmallInteger('page');
            $table->unsignedSmallInteger('line_from');
            $table->unsignedSmallInteger('line_to');
            $table->string('status', 12)->default('suggested'); // suggested | approved | rejected
            $table->string('source', 12)->default('reviewer'); // ai | reviewer
            $table->unsignedTinyInteger('confidence')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['book', 'page']);
        });
        Schema::create('glossary_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('term_en', 120);
            $table->string('term_kn', 160)->nullable();
            $table->string('meaning_en', 300);
            $table->string('meaning_kn', 400)->nullable();
            $table->string('example', 300)->nullable();
            $table->string('status', 12)->default('draft'); // draft | approved
            $table->string('source', 12)->default('ai');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['unit_id', 'term_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glossary_terms');
        Schema::dropIfExists('ncert_refs');
    }
};
