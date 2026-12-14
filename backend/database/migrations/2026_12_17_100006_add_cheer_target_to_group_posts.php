<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10 learner promise: a group cheers a member whose days have gone quiet ("Your group is cheering for you"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_posts', function (Blueprint $t) {
            $t->foreignId('to_student_id')->nullable()->after('post_id')->constrained('students')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('group_posts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('to_student_id');
        });
    }
};
