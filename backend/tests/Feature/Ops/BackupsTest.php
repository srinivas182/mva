<?php

namespace Tests\Feature\Ops;

use App\Models\Backup;
use App\Models\User;
use App\Services\Ops\Backups;
use App\Services\Ops\Health;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 15A: backups, the restore drill, pruning and the health checks that watch them. */
class BackupsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_backup_is_made_read_back_and_a_tampered_one_fails_the_drill(): void
    {
        Storage::fake('local');
        User::factory()->count(3)->create();
        $hq = User::factory()->hqAdmin()->create();

        $this->actingAs($hq)->post('/hq/system/backups')->assertSessionHas('success');
        $b = Backup::query()->sole();
        $this->assertSame('ok', $b->status);
        $this->assertSame(4, $b->tables['users']);
        Storage::disk('local')->assertExists($b->path);

        $this->post("/hq/system/backups/{$b->id}/verify")->assertSessionHas('success');
        $this->assertTrue($b->fresh()->verify_ok);
        $this->assertStringContainsString('row counts match', $b->fresh()->verify_note);

        Storage::disk('local')->put($b->path, 'not a database');
        $this->artisan('mva:backup-verify')->assertExitCode(1);
        $this->assertFalse($b->fresh()->verify_ok);
        $this->assertStringContainsString('checksum', $b->fresh()->verify_note);
    }

    public function test_old_backups_are_pruned_and_health_watches_the_scheduler_and_backups(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-14 10:00'); // a Monday, so the weekly copies line up the same way on every run date
        $health = fn () => collect(app(Health::class)->checks())->keyBy('key');
        $this->assertSame('down', $health()['scheduler']['state']);
        $this->assertSame('down', $health()['backup']['state']);

        $this->artisan('mva:heartbeat')->assertExitCode(0);
        $this->assertNotNull(Cache::get(Health::HEARTBEAT));
        $this->assertSame('ok', $health()['scheduler']['state']);

        for ($i = 0; $i < 16; $i++) {
            $this->travel(1)->days();
            app(Backups::class)->run();
        }
        $this->assertSame(2, app(Backups::class)->prune()); // newest 14 kept (the newest of each week is among them)
        $this->assertSame(14, Backup::query()->count());
        $this->artisan('mva:backup')->assertExitCode(0); // makes one more and prunes the oldest
        $this->assertSame(14, Backup::query()->count());
        $this->assertSame('warn', $health()['backup']['state']); // made, but no restore drill yet
    }
}
