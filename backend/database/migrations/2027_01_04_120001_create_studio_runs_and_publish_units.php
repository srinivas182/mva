<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 28C: a chapter run with its estimate and budget cap, and when a chapter was published. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->json('topic_ids');
            $table->json('estimate');
            $table->decimal('budget', 10, 2);
            $table->string('status', 12)->default('running')->index(); // running, stopped (budget reached), done
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::table('units', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->after('class_level');
            $table->foreignId('published_by')->nullable()->after('published_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn('published_at');
        });
        Schema::dropIfExists('studio_runs');
    }
};
