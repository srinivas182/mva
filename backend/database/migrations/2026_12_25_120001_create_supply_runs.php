<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 16C: the nightly question-supply refill and what it made. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('cells')->default(0);
            $t->unsignedInteger('thin_cells')->default(0);
            $t->unsignedInteger('from_templates')->default(0);
            $t->unsignedInteger('ai_requested')->default(0);
            $t->decimal('estimate_inr', 10, 2)->default(0);
            $t->json('details')->nullable();
            $t->timestamps();
        });
        Schema::table('generation_runs', function (Blueprint $t) {
            $t->string('origin', 20)->nullable(); // supply = started by the nightly refill
        });
    }

    public function down(): void
    {
        Schema::table('generation_runs', function (Blueprint $t) {
            $t->dropColumn('origin');
        });
        Schema::dropIfExists('supply_runs');
    }
};
