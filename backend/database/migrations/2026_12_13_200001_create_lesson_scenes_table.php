<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 3D scenes built for each scene of a lesson script (shared scene format, see
 * packages/scene-engine), and model previews with the AI look-check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('scene_index');
            $table->json('doc');
            $table->decimal('duration', 6, 2)->default(0);
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->string('drafted_by', 10)->default('hq');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['content_item_id', 'scene_index']);
        });

        Schema::table('model_assets', function (Blueprint $table) {
            $table->json('previews')->nullable()->after('inspection');
            $table->json('look_check')->nullable()->after('previews');
        });
    }

    public function down(): void
    {
        Schema::table('model_assets', function (Blueprint $table) {
            $table->dropColumn(['previews', 'look_check']);
        });
        Schema::dropIfExists('lesson_scenes');
    }
};
