<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 19A: topic packs. Topic tests (test_attempts.topic_id) and which pack items a student has done
 * (notes read, formulas, traps, tips, examiner card), so the pack shows progress.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            $table->foreignId('topic_id')->nullable()->after('unit_id')->constrained()->nullOnDelete();
        });
        Schema::create('pack_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('item', 24);
            $table->timestamp('done_at');
            $table->unique(['student_id', 'topic_id', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pack_progress');
        Schema::table('test_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('topic_id');
        });
    }
};
