<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 23F: one tablet shared by brothers, sisters or friends (switch with a 4-digit PIN), and
 * college lab computers (sign in with the college lab code, mobile number and lab PIN).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_uid', 64);
            $table->string('kind', 10); // family | lab
            $table->string('platform', 10);
            $table->string('model', 80)->nullable();
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['device_uid', 'kind']);
        });

        Schema::create('shared_device_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shared_device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('pin_hash');
            $table->unsignedTinyInteger('failed')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['shared_device_id', 'student_id']);
        });

        Schema::create('lab_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('pin_hash');
            $table->unsignedTinyInteger('failed')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'partner_id']);
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->string('lab_code', 16)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropUnique(['lab_code']);
            $table->dropColumn('lab_code');
        });
        Schema::dropIfExists('lab_pins');
        Schema::dropIfExists('shared_device_members');
        Schema::dropIfExists('shared_devices');
    }
};
