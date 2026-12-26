<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 24D: app words in languages HQ adds (and Kannada gaps), drafted by AI or written by HQ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_translations', function (Blueprint $table) {
            $table->id();
            $table->string('language', 8);
            $table->string('key', 160);
            $table->text('text');
            $table->string('source', 10)->default('ai'); // ai | hq
            $table->timestamps();
            $table->unique(['language', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_translations');
    }
};
