<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 23A: the lecturer's question of the day for a batch (app and WhatsApp), the students'
 * answers, and the WhatsApp practice route (5 a day) with the student's WhatsApp choices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('day');
            $table->string('send_at', 5)->default('07:00');
            $table->string('reveal_at', 5)->default('19:00');
            $table->string('status', 10)->default('scheduled'); // scheduled, sent, revealed
            $table->timestamps();
            $table->unique(['batch_id', 'day']);
        });
        Schema::create('batch_question_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->json('answer');
            $table->boolean('correct');
            $table->string('channel', 10); // app, whatsapp
            $table->timestamps();
            $table->unique(['batch_question_id', 'student_id']);
        });
        Schema::create('whatsapp_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pending_kind', 10)->nullable(); // qotd, practice
            $table->unsignedBigInteger('pending_id')->nullable(); // batch_question or practice_session
            $table->date('practice_day')->nullable(); // the day today's 5 were started
            $table->timestamp('last_inbound_at')->nullable(); // opens WhatsApp's free 24-hour reply window
            $table->timestamps();
        });
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->boolean('whatsapp_ok')->default(false)->after('share_marks'); // question of the day on WhatsApp
            $table->boolean('whatsapp_practice')->default(false)->after('whatsapp_ok'); // 5 questions a day on WhatsApp
            $table->unsignedTinyInteger('whatsapp_hour')->default(18)->after('whatsapp_practice');
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropColumn(['whatsapp_ok', 'whatsapp_practice', 'whatsapp_hour']));
        Schema::dropIfExists('whatsapp_states');
        Schema::dropIfExists('batch_question_answers');
        Schema::dropIfExists('batch_questions');
    }
};
