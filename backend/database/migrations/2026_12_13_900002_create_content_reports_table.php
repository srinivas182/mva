<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5E: open publishing with student reports.
 *
 * - content_reports: "Report a problem" from students (and experts using the app) on a question,
 *   a lesson scene, a flashcard set, an examiner card or a 3D model.
 * - paused: set when enough different students report the same item; it is hidden from everyone
 *   until HQ fixes it or decides it is fine.
 */
return new class extends Migration
{
    private array $tables = ['questions', 'content_items', 'lesson_scenes', 'model_assets'];

    public function up(): void
    {
        foreach ($this->tables as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->boolean('paused')->default(false)->index());
        }

        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->morphs('reportable');
            $table->json('detail')->nullable(); // scene index, card number, lesson id
            $table->string('reason', 20); // wrong_answer, unclear, typo, model_wrong, other
            $table->text('note')->nullable();
            $table->string('status', 10)->default('open')->index(); // open, fixed, dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('seen_at')->nullable(); // the student has seen the "fixed, thank you" note
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
        foreach ($this->tables as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropIndex(['paused']);
                $table->dropColumn('paused');
            });
        }
    }
};
