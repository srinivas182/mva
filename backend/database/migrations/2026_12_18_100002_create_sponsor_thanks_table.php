<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 11E: a sponsored student may send an optional thank-you card (a ready-written line, never required, never named). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsor_thanks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sponsorship_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('card', 16);
            $t->timestamps();
            $t->unique(['sponsorship_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsor_thanks');
    }
};
