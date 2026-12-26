<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sprint 21D: HQ's visual score out of 10 per topic (a reviewer's score beside the automatic one)
| and "model needs" notes, so models are bought or rebuilt only for weak, high-traffic lessons.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_visuals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('review_score')->nullable();
            $table->string('leader_sample')->nullable();
            $table->string('need_kind', 20)->nullable();
            $table->text('needs')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_visuals');
    }
};
