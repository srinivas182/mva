<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 12C: counsellors MVA empanels; HQ checks qualifications before they see anything. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counsellor_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('qualification', 200);
            $t->string('registration_no', 60)->nullable(); // e.g. RCI registration
            $t->json('languages')->nullable();
            $t->text('phone')->nullable(); // encrypted: for crisis alerts and masked calls
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('on_duty')->default(false);
            $t->boolean('overnight')->default(false);
            $t->timestamps();
        });
        Schema::create('counsellor_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('counsellor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('crisis_flag_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('session_id')->nullable()->index(); // Sprint 12D
            $t->text('text'); // encrypted; only counsellors see notes
            $t->date('follow_up_on')->nullable();
            $t->timestamps();
            $t->index(['student_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counsellor_notes');
        Schema::dropIfExists('counsellor_profiles');
    }
};
