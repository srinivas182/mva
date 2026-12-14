<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 10A: colleges' lecturers (faculty) and mentors, batches, and students in batches. A student
 * is only in a batch once they (and a parent, for under-18s) agree to what lecturers will see.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_mentor')->default(false)->after('partner_id'); // a lecturer who also mentors
        });
        Schema::create('batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('exam_choice', 8); // neet, jee, both
            $t->unsignedSmallInteger('exam_year');
            $t->string('code', 16)->unique(); // CLASS-XXXX-XX: students join with it
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('batch_faculty', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete(); // null: all subjects (class teacher)
            $t->timestamps();
            $t->unique(['batch_id', 'user_id', 'subject_id']);
        });
        Schema::create('batch_students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('phone', 16)->nullable(); // added by number before the student signed up
            $t->string('status', 16); // invited, waiting_parent, active, declined, parent_declined, left
            $t->string('joined_via', 8); // code, seat, added
            $t->timestamp('agreed_at')->nullable();
            $t->timestamp('parent_answered_at')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->timestamps();
            $t->unique(['batch_id', 'student_id']);
            $t->index(['phone', 'status']);
        });
        Schema::table('seats', function (Blueprint $t) {
            $t->foreignId('batch_id')->nullable()->after('partner_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seats', fn (Blueprint $t) => $t->dropConstrainedForeignId('batch_id'));
        Schema::dropIfExists('batch_students');
        Schema::dropIfExists('batch_faculty');
        Schema::dropIfExists('batches');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_mentor'));
    }
};
