<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10F: students without a college mentor can ask for an MVA mentor; HQ assigns one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('status', 10)->default('open')->index(); // open, assigned, cancelled
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_requests');
    }
};
