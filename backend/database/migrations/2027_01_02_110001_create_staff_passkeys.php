<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 26B: passkeys (WebAuthn) for staff: a fingerprint, face or security key that a fake site cannot relay. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_passkeys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('credential_id', 700)->unique(); // base64url
            $t->text('public_key'); // PEM
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_passkeys');
    }
};
