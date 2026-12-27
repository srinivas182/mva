<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 26D: backups are encrypted, and a second copy goes to an off-site store that cannot delete it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backups', function (Blueprint $t) {
            $t->boolean('encrypted')->default(false);
            $t->string('offsite_disk', 40)->nullable();
            $t->string('offsite_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('backups', fn (Blueprint $t) => $t->dropColumn(['encrypted', 'offsite_disk', 'offsite_path']));
    }
};
