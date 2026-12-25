<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 19B: a chapter's concept map (links between its topics), drafted by AI and checked before students see it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapter_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('links');
            $table->string('status', 16)->default('approved'); // approved | paused
            $table->string('provider', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chapter_maps');
    }
};
