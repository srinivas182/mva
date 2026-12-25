<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 16B: duplicate checks at scale.
 * - skeleton: the question with every number replaced, so "same question, new numbers" is found.
 * - family_key: questions that teach the same thing (one template, or one skeleton); a student meets one per family at a time.
 * - question_bands: MinHash LSH buckets, so near-copies are found across topics and exams without comparing every pair.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $t) {
            $t->string('skeleton', 64)->nullable()->index();
            $t->string('family_key', 80)->nullable()->index();
        });
        Schema::table('past_questions', function (Blueprint $t) {
            $t->string('skeleton', 64)->nullable()->index();
        });
        Schema::create('question_bands', function (Blueprint $t) {
            $t->id();
            $t->string('owner', 1); // q = question, p = past question
            $t->unsignedBigInteger('owner_id');
            $t->unsignedTinyInteger('band');
            $t->string('bucket', 16);
            $t->index(['band', 'bucket']);
            $t->index(['owner', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_bands');
        Schema::table('past_questions', function (Blueprint $t) {
            $t->dropIndex(['skeleton']);
            $t->dropColumn('skeleton');
        });
        Schema::table('questions', function (Blueprint $t) {
            $t->dropIndex(['skeleton']);
            $t->dropIndex(['family_key']);
            $t->dropColumn(['skeleton', 'family_key']);
        });
    }
};
