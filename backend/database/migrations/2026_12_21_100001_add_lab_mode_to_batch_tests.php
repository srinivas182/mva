<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14A: lab mode. A lecturer runs a mock for the whole batch in the college computer lab:
 * students join with a short code, wait, and everyone starts together when the lecturer presses
 * Start, with the same finishing time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batch_tests', function (Blueprint $t) {
            $t->string('mode', 10)->default('window')->after('kind'); // window, lab (14A), paper (14B)
            $t->string('lab_code', 8)->nullable()->unique()->after('mode');
            $t->timestamp('started_at')->nullable()->after('closes_at');
            $t->unsignedSmallInteger('minutes')->nullable()->after('started_at');
        });
        Schema::create('batch_test_joins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['batch_test_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_test_joins');
        Schema::table('batch_tests', function (Blueprint $t) {
            $t->dropUnique(['lab_code']);
            $t->dropColumn(['mode', 'lab_code', 'started_at', 'minutes']);
        });
    }
};
