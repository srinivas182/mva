<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 14D: what a student has ticked on their exam-day checklist (items are HQ's approved list). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_checklist_ticks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('exam_code', 30);
            $table->string('item', 40);
            $table->timestamps();
            $table->unique(['student_id', 'exam_code', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_checklist_ticks');
    }
};
