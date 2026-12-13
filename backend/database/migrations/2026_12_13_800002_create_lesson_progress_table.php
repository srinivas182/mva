<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4B: how far a student has got in each lesson, and how the "now you try" steps went. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('scene_index')->default(0); // furthest scene reached
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedTinyInteger('try_level')->default(1); // "now you try" level reached
            $table->unsignedSmallInteger('try_right')->default(0);
            $table->unsignedSmallInteger('try_wrong')->default(0);
            $table->boolean('offline')->default(false); // last progress came from a downloaded copy
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'content_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_progress');
    }
};
