<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 17C: stepping stones after a wrong answer (easier questions on the same idea, then the idea again). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practice_sessions', function (Blueprint $t) {
            $t->json('steps')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('practice_sessions', fn (Blueprint $t) => $t->dropColumn('steps'));
    }
};
