<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 24E: a lesson video per language (English, and Kannada when HQ builds it). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_videos', function (Blueprint $table) {
            $table->string('language', 8)->default('en');
        });
        Schema::table('lesson_videos', function (Blueprint $table) {
            $table->dropUnique(['content_item_id', 'kind', 'trap_index']);
            $table->unique(['content_item_id', 'kind', 'trap_index', 'language']);
        });
    }

    public function down(): void
    {
        Schema::table('lesson_videos', function (Blueprint $table) {
            $table->dropUnique(['content_item_id', 'kind', 'trap_index', 'language']);
            $table->unique(['content_item_id', 'kind', 'trap_index']);
            $table->dropColumn('language');
        });
    }
};
