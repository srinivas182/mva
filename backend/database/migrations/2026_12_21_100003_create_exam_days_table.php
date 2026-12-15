<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14C: Mayura Exam Day. Once a month, a full mock at the real exam's time for every
 * student of that exam, on phone, computer or paper. No rank: a personal readiness report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $t->string('title', 120);
            $t->timestamp('starts_at');
            $t->unsignedSmallInteger('join_minutes')->default(30); // how late a student can still start
            $t->unsignedSmallInteger('minutes');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->unique(['exam_id', 'starts_at']);
        });
        Schema::table('test_attempts', function (Blueprint $t) {
            $t->foreignId('exam_day_id')->nullable()->after('batch_test_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('test_attempts', fn (Blueprint $t) => $t->dropConstrainedForeignId('exam_day_id'));
        Schema::dropIfExists('exam_days');
    }
};
