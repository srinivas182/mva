<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 20C: MVA's own worked solution for each past-paper question, for a solve-with-me board video. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('past_questions', function (Blueprint $table) {
            $table->json('solution_steps')->nullable()->after('concept');
            $table->string('solution_trap', 300)->nullable()->after('solution_steps');
            $table->string('solution_status', 20)->nullable()->after('solution_trap');
        });
    }

    public function down(): void
    {
        Schema::table('past_questions', function (Blueprint $table) {
            $table->dropColumn(['solution_steps', 'solution_trap', 'solution_status']);
        });
    }
};
