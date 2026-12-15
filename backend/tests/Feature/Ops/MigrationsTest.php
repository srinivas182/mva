<?php

namespace Tests\Feature\Ops;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Sprint 15A: database upgrades are fully reversible (project rule), checked on every change. */
class MigrationsTest extends TestCase
{
    use DatabaseMigrations;

    /** Every migration can be undone (project rule: database upgrades are fully reversible). */
    public function test_every_migration_rolls_back_and_forward_again(): void
    {
        $this->artisan('migrate:reset', ['--force' => true])->assertExitCode(0);
        $this->assertSame(['migrations'], array_values(array_diff(Schema::getTableListing(schemaQualified: false), ['sqlite_sequence'])));
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('issues'));
    }
}
