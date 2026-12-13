<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 9A: one reminder of each kind per plan end, so nobody gets the same message twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12); // soon | ended
            $t->date('ends_on');
            $t->string('student_status', 10)->nullable(); // sent | failed | logged
            $t->string('parent_status', 10)->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'kind', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_reminders');
    }
};
