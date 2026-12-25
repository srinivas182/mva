<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 20D: a doubt the AI teacher was unsure of goes first to the student's own lecturer, then to experts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('expert_at')->constrained()->nullOnDelete();
            $table->foreignId('lecturer_id')->nullable()->after('batch_id')->constrained('users')->nullOnDelete();
            $table->timestamp('lecturer_until')->nullable()->after('lecturer_id');
            $table->string('answered_by_role', 12)->nullable()->after('lecturer_until');
            $table->index(['lecturer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->dropIndex(['lecturer_id', 'status']);
            $table->dropConstrainedForeignId('lecturer_id');
            $table->dropConstrainedForeignId('batch_id');
            $table->dropColumn(['lecturer_until', 'answered_by_role']);
        });
    }
};
