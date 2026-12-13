<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 3A: students sign in with a mobile OTP (WhatsApp first, SMS backup), one active phone
 * plus web for study, and consent records (the student's own, and a parent's for under-18s).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16)->unique(); // E.164, +91XXXXXXXXXX
            $table->string('name', 80)->nullable();
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->unsignedTinyInteger('birth_month')->nullable();
            $table->string('status', 24)->default('active'); // active, consent_withdrawn, suspended
            $table->string('consent_state', 24)->default('needed'); // needed, parent_pending, granted, withdrawn
            $table->unsignedTinyInteger('device_switch_allowance')->default(2);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16)->index();
            $table->string('purpose', 20); // login
            $table->string('code_hash', 64);
            $table->string('channel', 10); // whatsapp, sms
            $table->unsignedTinyInteger('sends')->default(1);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('device_uid', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('last_sent_at');
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('student_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('device_uid', 64);
            $table->string('platform', 10); // android, ios, web
            $table->string('kind', 10); // phone, web
            $table->string('model', 80)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->timestamp('bound_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 40)->nullable(); // switched, hq_reset, signed_out
            $table->timestamps();
            $table->index(['student_id', 'kind', 'revoked_at']);
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('given_by', 10); // student, parent
            $table->string('parent_phone', 16)->nullable();
            $table->string('parent_name', 80)->nullable();
            $table->string('relation', 20)->nullable();
            $table->string('notice_version', 20);
            $table->json('purposes');
            $table->string('status', 12); // pending, granted, withdrawn, expired
            $table->string('method', 20); // in_app, whatsapp_link, sms_link
            $table->string('token_hash', 64)->nullable()->unique();
            $table->unsignedTinyInteger('sends')->default(0);
            $table->json('evidence')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'given_by', 'status']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 20); // student, parent, user, system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 60);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('consents');
        Schema::dropIfExists('student_devices');
        Schema::dropIfExists('otp_challenges');
        Schema::dropIfExists('students');
    }
};
