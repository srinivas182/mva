<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18D: the improvement promise — a free month and a mentor review when the plan was followed and readiness did not rise. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promise_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('readiness_before');
            $table->unsignedTinyInteger('readiness_now');
            $table->unsignedTinyInteger('weeks_on_plan');
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('review_status', 16)->default('pending'); // pending | done
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promise_claims');
    }
};
