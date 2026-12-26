<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 23E: alumni mentors — past MVA students who volunteer, checked by HQ — and students'
 * requests to one from their own district. Mentoring then runs inside MVA's mentor system
 * (screened notes, cheers, goals and check-ins); phone numbers are never shared.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alumni_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('district', 60);
            $table->string('state', 40)->default('Karnataka');
            $table->json('languages')->nullable();
            $table->string('now_studying', 160); // e.g. "MBBS, Mysore Medical College"
            $table->string('exam', 8); // neet, jee
            $table->unsignedSmallInteger('exam_year');
            $table->string('story', 400)->nullable(); // a short note in their own words
            $table->unsignedTinyInteger('max_students')->default(5);
            $table->timestamp('verified_at')->nullable(); // HQ checked who they are and their MVA account
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('alumni_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->string('message', 300)->nullable();
            $table->string('status', 10)->default('pending'); // pending, accepted, declined, cancelled
            $table->timestamps();
            $table->index(['mentor_id', 'status']);
        });
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->string('district', 60)->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropColumn('district'));
        Schema::dropIfExists('alumni_requests');
        Schema::dropIfExists('alumni_profiles');
    }
};
