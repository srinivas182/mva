<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18C: "explain it back" — the student's own explanation of a solved question and the kind check. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('explain_backs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('practice_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->text('text');
            $table->string('verdict', 16); // got_it | almost | not_yet | unchecked
            $table->json('feedback')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('explain_backs');
    }
};
