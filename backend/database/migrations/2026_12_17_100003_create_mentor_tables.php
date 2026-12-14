<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10C: mentors, their caseloads, what they send students, check-in records and counsellor referrals. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained()->cascadeOnDelete(); // null: an MVA mentor
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
            $t->index(['student_id', 'ended_at']);
            $t->index(['mentor_id', 'ended_at']);
        });
        Schema::create('mentor_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8); // cheer, note, goal
            $t->string('card', 20)->nullable();
            $t->string('text', 400);
            $t->string('metric', 20)->nullable(); // goal: practice_sessions, tests, study_days
            $t->unsignedTinyInteger('target')->nullable();
            $t->unsignedTinyInteger('student_target')->nullable();
            $t->string('goal_status', 10)->nullable(); // proposed, accepted, changed
            $t->date('week_of')->nullable();
            $t->timestamp('seen_at')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamps();
            $t->index(['student_id', 'created_at']);
        });
        Schema::create('mentor_checkins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('week_of');
            $t->string('text', 600);
            $t->timestamps();
            $t->index(['student_id', 'week_of']);
        });
        Schema::create('counsellor_referrals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('referrer_role', 10); // mentor, lecturer
            $t->string('reason', 24); // a category only; never wellbeing detail
            $t->string('status', 12)->default('open')->index(); // open, picked_up, closed
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counsellor_referrals');
        Schema::dropIfExists('mentor_checkins');
        Schema::dropIfExists('mentor_messages');
        Schema::dropIfExists('mentor_assignments');
    }
};
