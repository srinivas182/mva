<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12B: Saathi messages (private, deleted after 30 days; flagged ones kept 90 days for the
 * counsellor's follow-up) and crisis flags with a response time for the counsellor on duty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saathi_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('role', 8); // student, saathi
            $t->text('text'); // encrypted
            $t->string('risk', 8)->default('none');
            $t->string('tool', 12)->nullable();
            $t->boolean('flagged')->default(false);
            $t->timestamps();
            $t->index(['student_id', 'id']);
        });
        Schema::create('crisis_flags', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('source', 10); // saathi, checkin, mayura, callback
            $t->string('level', 8); // crisis, concern
            $t->text('excerpt')->nullable(); // encrypted: only the flagged words, for the counsellor
            $t->string('status', 12)->default('open')->index(); // open, acknowledged, closed
            $t->foreignId('counsellor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('due_at')->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->string('outcome', 20)->nullable(); // reached, safe_plan, referred_emergency, parent_contacted, no_answer, other
            $t->timestamp('parent_contacted_at')->nullable();
            $t->string('parent_reason', 300)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crisis_flags');
        Schema::dropIfExists('saathi_messages');
    }
};
