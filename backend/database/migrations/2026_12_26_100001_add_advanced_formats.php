<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sprint 21A: JEE Advanced formats.
| - passages: one passage (a "question stem") shared by two or more questions.
| - questions.lists: List-I and List-II for matching-list questions (answer_type "match").
| - test_responses.partial: an answer that earned partial marks (one or more correct).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->string('source', 20)->default('generated');
            $table->timestamps();
        });
        Schema::table('questions', function (Blueprint $table) {
            $table->json('lists')->nullable()->after('options');
            $table->foreignId('passage_id')->nullable()->after('topic_id')->constrained()->nullOnDelete();
        });
        Schema::table('test_responses', function (Blueprint $table) {
            $table->boolean('partial')->default(false)->after('correct');
        });
    }

    public function down(): void
    {
        Schema::table('test_responses', fn (Blueprint $t) => $t->dropColumn('partial'));
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('passage_id');
            $table->dropColumn('lists');
        });
        Schema::dropIfExists('passages');
    }
};
