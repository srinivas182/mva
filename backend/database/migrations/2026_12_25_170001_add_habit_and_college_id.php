<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 17D: the student's own daily goal, and the college ID (one ID, one account per college). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_profiles', function (Blueprint $t) {
            $t->unsignedSmallInteger('daily_goal')->nullable(); // questions a day, chosen by the student
        });
        Schema::table('partners', function (Blueprint $t) {
            $t->boolean('require_college_id')->default(false);
        });
        Schema::table('batch_students', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->string('college_id', 40)->nullable();
            $t->unique(['partner_id', 'college_id']);
        });
    }

    public function down(): void
    {
        Schema::table('batch_students', function (Blueprint $t) {
            $t->dropUnique(['partner_id', 'college_id']);
            $t->dropConstrainedForeignId('partner_id');
            $t->dropColumn('college_id');
        });
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn('require_college_id'));
        Schema::table('student_profiles', fn (Blueprint $t) => $t->dropColumn('daily_goal'));
    }
};
