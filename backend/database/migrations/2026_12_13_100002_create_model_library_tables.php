<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 3D model library: the shopping list of models lessons need (with CGTrader prompts) and the
 * uploaded models with their checks. Every model is labelled "AI-generated 3D illustration".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_assets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('subject')->nullable()->index();
            $table->json('tags')->nullable();
            $table->string('source', 30)->default('cgtrader_ai');
            $table->text('prompt')->nullable();
            $table->string('original_path');
            $table->string('optimised_path')->nullable();
            $table->unsignedBigInteger('original_bytes')->default(0);
            $table->unsignedBigInteger('optimised_bytes')->nullable();
            $table->unsignedInteger('triangles')->nullable();
            $table->unsignedInteger('max_texture')->nullable();
            $table->json('parts')->nullable();
            $table->json('inspection')->nullable();
            $table->string('status', 20)->default('processing')->index();
            $table->boolean('high_risk')->default(false);
            $table->string('label')->default('AI-generated 3D illustration');
            $table->text('error')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('model_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('key')->unique();
            $table->string('subject')->nullable();
            $table->text('prompt')->nullable();
            $table->json('parts')->nullable();
            $table->boolean('high_risk')->default(false);
            $table->json('used_in')->nullable();
            $table->string('status', 20)->default('needed')->index();
            $table->foreignId('model_asset_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_requests');
        Schema::dropIfExists('model_assets');
    }
};
