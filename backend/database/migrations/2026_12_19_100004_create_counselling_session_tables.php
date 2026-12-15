<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 12D: counsellors' weekly availability, booked sessions (phone, video or chat) and session chat messages. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counsellor_availability', function (Blueprint $t) {
            $t->id();
            $t->foreignId('counsellor_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday'); // 1 Monday … 7 Sunday
            $t->string('start_time', 5);
            $t->string('end_time', 5);
            $t->timestamps();
        });
        Schema::create('counselling_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('counsellor_id')->constrained('users')->cascadeOnDelete();
            $t->timestamp('starts_at')->index();
            $t->unsignedSmallInteger('minutes')->default(30);
            $t->string('mode', 6); // phone, video, chat
            $t->string('status', 10)->default('booked')->index(); // booked, done, missed, cancelled
            $t->string('video_url', 200)->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->string('cancelled_by', 10)->nullable(); // student, counsellor
            $t->unsignedTinyInteger('reschedules')->default(0);
            $t->timestamps();
            $t->index(['counsellor_id', 'starts_at']);
        });
        Schema::create('counselling_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('counselling_session_id')->constrained()->cascadeOnDelete();
            $t->string('from', 10); // student, counsellor
            $t->text('text'); // encrypted
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counselling_messages');
        Schema::dropIfExists('counselling_sessions');
        Schema::dropIfExists('counsellor_availability');
    }
};
