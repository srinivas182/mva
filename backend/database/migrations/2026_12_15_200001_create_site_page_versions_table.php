<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 8B: page builder drafts, approval and version history with one-click revert. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_pages', function (Blueprint $table) {
            $table->string('theme', 12)->default('ink')->after('blocks');
        });
        Schema::create('site_page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->string('description', 300)->nullable();
            $table->string('theme', 12)->default('ink');
            $table->json('blocks');
            $table->string('status', 12)->index(); // draft, pending, published, replaced
            $table->string('note', 300)->nullable(); // why it was sent back, or "Reverted to version 3"
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['site_page_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_page_versions');
        Schema::table('site_pages', fn (Blueprint $table) => $table->dropColumn('theme'));
    }
};
