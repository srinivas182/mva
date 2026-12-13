<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ask Mayura (Sprint 7B): doubts from anywhere in the app, typed, spoken or as a photo of a question. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->string('source', 12)->default('lesson')->after('student_id'); // lesson, mayura
            $table->string('photo_path')->nullable()->after('question');
            $table->text('photo_text')->nullable()->after('photo_path');
            $table->string('via', 8)->default('text')->after('photo_text'); // text, voice, photo
        });
    }

    public function down(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->dropColumn(['source', 'photo_path', 'photo_text', 'via']);
        });
    }
};
