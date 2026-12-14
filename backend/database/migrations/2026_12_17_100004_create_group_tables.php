<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10D: study groups (college, open, friends), their feed, weekly challenges, reports and blocks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_groups', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 8)->index(); // college, open, friends
            $t->string('name', 80);
            $t->foreignId('batch_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->string('exam_choice', 8)->nullable(); // neet, jee, both
            $t->unsignedSmallInteger('exam_year')->nullable();
            $t->string('state', 40)->nullable();
            $t->string('subject', 40)->nullable();
            $t->string('code', 16)->nullable()->unique(); // friends: GRP-XXXX-XX
            $t->foreignId('owner_id')->nullable()->constrained('students')->nullOnDelete();
            $t->string('goal_kind', 10)->nullable(); // questions, minutes
            $t->unsignedSmallInteger('goal')->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('chat_on')->default(false); // Sprint 10F: friends groups only
            $t->timestamps();
        });
        Schema::create('group_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('nickname', 24)->nullable();
            $t->timestamp('studying_until')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->timestamp('hidden_at')->nullable(); // reported by several members: hidden until HQ looks
            $t->timestamps();
            $t->unique(['study_group_id', 'student_id']);
        });
        Schema::create('group_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8); // preset, cheer, share, chat
            $t->string('preset', 16)->nullable();
            $t->foreignId('post_id')->nullable()->constrained('group_posts')->cascadeOnDelete(); // a cheer on a post
            $t->foreignId('question_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('content_item_id')->nullable()->constrained()->nullOnDelete(); // a flashcard set
            $t->unsignedSmallInteger('card')->nullable(); // which card in the set
            $t->string('text', 500)->nullable(); // chat only (Sprint 10F)
            $t->timestamp('hidden_at')->nullable();
            $t->timestamps();
            $t->index(['study_group_id', 'id']);
        });
        Schema::create('group_challenges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_group_id')->constrained()->cascadeOnDelete();
            $t->date('week_of');
            $t->unsignedTinyInteger('level');
            $t->json('question_ids');
            $t->timestamps();
            $t->unique(['study_group_id', 'week_of']);
        });
        Schema::create('group_challenge_answers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_challenge_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_id')->constrained()->cascadeOnDelete();
            $t->boolean('correct');
            $t->timestamps();
            $t->unique(['group_challenge_id', 'student_id', 'question_id'], 'gca_unique');
        });
        Schema::create('group_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reporter_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('students')->cascadeOnDelete();
            $t->foreignId('group_post_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('reason', 16);
            $t->string('status', 10)->default('open')->index(); // open, kept, removed
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('group_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('blocked_id')->constrained('students')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'blocked_id']);
        });
    }

    public function down(): void
    {
        foreach (['group_blocks', 'group_reports', 'group_challenge_answers', 'group_challenges', 'group_posts', 'group_members', 'study_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
