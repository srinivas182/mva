<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15A: pilot hardening. Issues (server errors, app crashes, slow screens, failed syncs)
 * grouped by fingerprint, backups with their checks, and replay protection for lesson progress.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('source', 10); // server, app, web
            $table->string('kind', 10); // error, crash, slow, sync
            $table->string('title', 300);
            $table->text('detail')->nullable(); // first lines of the stack, personal details removed
            $table->json('context')->nullable(); // route or screen, platform, app version, timings
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->string('release', 40)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable(); // last time it went to Sentry
            $table->string('sentry_event_id', 40)->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'last_seen_at']);
        });

        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 10); // pgsql, sqlite
            $table->string('disk', 30);
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->json('tables')->nullable(); // table → row count when the backup was made
            $table->string('status', 10); // ok, failed
            $table->text('note')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('verify_ok')->nullable();
            $table->text('verify_note')->nullable();
            $table->timestamps();
        });

        Schema::table('lesson_progress', function (Blueprint $table) {
            $table->json('client_ids')->nullable(); // last offline updates applied, so a replay is not counted twice
        });
    }

    public function down(): void
    {
        Schema::table('lesson_progress', fn (Blueprint $table) => $table->dropColumn('client_ids'));
        Schema::dropIfExists('backups');
        Schema::dropIfExists('issues');
    }
};
