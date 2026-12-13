<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 3B: every chargeable action is counted (AI tokens, messages, video data, voice
 * characters, presenter and render seconds). Only quantities are stored; rupees are worked
 * out from HQ's current rates when reports are shown, so a rate change applies everywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->string('category', 16); // ai, message, video, voice, presenter, render
            $table->string('purpose', 12); // student (running cost), production (content making)
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 40);
            $table->string('unit', 24); // tokens_in, tokens_out, whatsapp_auth, whatsapp_utility, sms, gb, characters, seconds
            $table->decimal('quantity', 18, 4);
            $table->date('day');
            $table->string('source', 60)->nullable(); // e.g. video:12, otp, consent
            $table->timestamp('created_at')->useCurrent();
            $table->index(['category', 'day']);
            $table->index(['purpose', 'day']);
            $table->unique(['category', 'provider', 'unit', 'day', 'source'], 'usage_daily_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_events');
    }
};
