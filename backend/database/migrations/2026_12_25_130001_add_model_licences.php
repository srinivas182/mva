<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 16D: where each 3D model came from, its licence and the credit it needs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('model_assets', function (Blueprint $t) {
            $t->string('source_url', 500)->nullable();
            $t->string('licence', 30)->nullable();
            $t->string('credit', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('model_assets', function (Blueprint $t) {
            $t->dropColumn(['source_url', 'licence', 'credit']);
        });
    }
};
