<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10B: what lecturers set for a batch: a focus chapter, batch tests in a time window, and a trap of the week. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_focuses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $t->date('week_of');
            $t->unsignedInteger('students')->default(0); // how many plans it reached
            $t->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('batch_tests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16); // chapter, mini_mock
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 120);
            $t->timestamp('opens_at');
            $t->timestamp('closes_at');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('test_attempts', function (Blueprint $t) {
            $t->foreignId('batch_test_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::create('batch_traps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_id')->constrained()->cascadeOnDelete();
            $t->string('note', 300)->nullable(); // the lecturer's own words on the trap
            $t->date('week_of');
            $t->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['batch_id', 'week_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_traps');
        Schema::table('test_attempts', fn (Blueprint $t) => $t->dropConstrainedForeignId('batch_test_id'));
        Schema::dropIfExists('batch_tests');
        Schema::dropIfExists('batch_focuses');
    }
};
