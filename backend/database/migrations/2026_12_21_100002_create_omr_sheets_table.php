<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14B: printed answer sheets. Each sheet carries a code in its strip, so a photo of it is
 * matched to the right student and paper; what was read is kept until it is confirmed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batch_tests', function (Blueprint $t) {
            $t->json('paper')->nullable()->after('minutes'); // a class paper test: one paper for everyone
        });
        Schema::create('omr_sheets', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('code')->unique();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('test_attempt_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('batch_test_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('questions');
            $t->string('status', 12)->default('printed'); // printed, read, done
            $t->json('read')->nullable(); // marks per question as read from the photo
            $t->string('photo_path')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['batch_test_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('omr_sheets');
        Schema::table('batch_tests', fn (Blueprint $t) => $t->dropColumn('paper'));
    }
};
