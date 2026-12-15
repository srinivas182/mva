<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 11: sponsors first. Organisations and CSR partners buy seats in bulk or sponsor a whole
 * college for an academic year; every student the college confirms learns free. Billing reuses
 * seat orders (per confirmed student, paid in advance for the estimated strength, topped up later).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $t) {
            $t->boolean('is_government')->default(false)->after('kind');
            $t->boolean('seeking_sponsor')->default(false)->after('is_government');
            $t->string('college_code', 16)->nullable()->unique()->after('seeking_sponsor'); // COL-XXXX-XX: students join to be confirmed
            $t->unsignedInteger('strength')->nullable()->after('college_code'); // Class 11-12 science students, estimated
            $t->string('district', 80)->nullable()->after('city');
        });
        Schema::create('sponsorships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sponsor_id')->constrained('partners')->cascadeOnDelete();
            $t->foreignId('college_id')->nullable()->constrained('partners')->nullOnDelete();
            $t->string('college_request', 300)->nullable(); // a college the sponsor named that is not on MVA yet
            $t->foreignId('package_id')->constrained();
            $t->string('academic_year', 9); // 2026-27
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedInteger('est_students');
            $t->string('status', 12)->default('requested')->index(); // requested, invoiced, active, ended, cancelled
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('seat_orders', function (Blueprint $t) {
            $t->foreignId('sponsorship_id')->nullable()->after('partner_id')->constrained()->nullOnDelete();
        });
        Schema::table('seats', function (Blueprint $t) {
            $t->foreignId('sponsorship_id')->nullable()->after('seat_order_id')->constrained()->nullOnDelete(); // used only through the college's confirmation
        });
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->foreignId('sponsorship_id')->nullable()->after('package_id')->constrained()->nullOnDelete();
        });
        Schema::create('college_students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete(); // the college
            $t->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('name', 120)->nullable();
            $t->string('class_level', 4)->nullable(); // 11, 12
            $t->string('phone', 16)->nullable();
            $t->string('status', 10)->default('pending')->index(); // pending (asked to join), confirmed, removed
            $t->string('source', 6); // list, code
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('confirmed_at')->nullable();
            $t->foreignId('seat_id')->nullable()->constrained()->nullOnDelete(); // the sponsored seat in use
            $t->timestamps();
            $t->unique(['partner_id', 'phone']);
            $t->index(['partner_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('college_students');
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropConstrainedForeignId('sponsorship_id'));
        Schema::table('seats', fn (Blueprint $t) => $t->dropConstrainedForeignId('sponsorship_id'));
        Schema::table('seat_orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('sponsorship_id'));
        Schema::dropIfExists('sponsorships');
        Schema::table('partners', fn (Blueprint $t) => $t->dropUnique(['college_code']));
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['is_government', 'seeking_sponsor', 'college_code', 'strength', 'district']));
    }
};
