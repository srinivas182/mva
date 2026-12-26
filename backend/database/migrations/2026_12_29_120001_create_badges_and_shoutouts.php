<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 23C: effort and mastery badges, and the student's opt-in to weekly effort shout-outs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('badge', 32);
            $table->timestamp('earned_at');
            $table->timestamps();
            $table->unique(['student_id', 'badge']);
        });
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->boolean('shoutout_ok')->default(false)->after('whatsapp_hour'); // may be named in the batch's weekly effort shout-outs
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropColumn('shoutout_ok'));
        Schema::dropIfExists('student_badges');
    }
};
