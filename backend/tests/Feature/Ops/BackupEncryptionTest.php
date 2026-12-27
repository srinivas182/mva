<?php

namespace Tests\Feature\Ops;

use App\Models\Backup;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Ops\BackupCrypto;
use App\Services\Ops\Backups;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 26D: encrypted backups with their own key, an off-site copy, and a drill that proves the key opens them. */
class BackupEncryptionTest extends TestCase
{
    use DatabaseMigrations;

    public function test_backups_are_encrypted_copied_off_site_and_opened_by_the_drill(): void
    {
        Storage::fake('local');
        Storage::fake('offsite');
        config(['filesystems.backup_key' => BackupCrypto::newKey(), 'filesystems.backup_offsite_disk' => 'offsite']);
        User::factory()->count(2)->create(['name' => 'Asha Visible Name']);

        $b = app(Backups::class)->run();
        $this->assertSame('ok', $b->status);
        $this->assertTrue($b->encrypted);
        $this->assertStringEndsWith('.sqlite.enc', $b->path);
        $raw = Storage::disk('local')->get($b->path);
        $this->assertStringStartsWith('MVAB1', $raw);
        $this->assertStringNotContainsString('Asha Visible Name', $raw, 'nothing readable without the key');
        $this->assertSame($raw, Storage::disk('offsite')->get($b->offsite_path), 'the same encrypted file off-site');

        $this->assertTrue(app(Backups::class)->verify($b)->verify_ok);

        // A different key cannot open it, and pruning never touches the off-site copy.
        config(['filesystems.backup_key' => BackupCrypto::newKey()]);
        $this->assertFalse(app(Backups::class)->verify($b->fresh())->verify_ok);
        $this->assertStringContainsString('could not be decrypted', $b->fresh()->verify_note);
        $b->update(['created_at' => now()->subYear()]);
        for ($i = 0; $i < 15; $i++) {
            Backup::query()->create(['driver' => 'sqlite', 'disk' => 'local', 'path' => "backups/x{$i}", 'status' => 'ok']);
        }
        app(Backups::class)->prune();
        Storage::disk('offsite')->assertExists($b->offsite_path);
    }

    public function test_a_cut_short_or_altered_file_never_opens(): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        $plain = tempnam(sys_get_temp_dir(), 't');
        file_put_contents($plain, random_bytes(2_500_000));
        $enc = $plain.'.enc';
        BackupCrypto::encryptFile($plain, $enc, $key);
        BackupCrypto::decryptFile($enc, $plain.'.out', $key);
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $plain.'.out'));

        file_put_contents($enc.'.cut', substr((string) file_get_contents($enc), 0, 1_200_000));
        $this->expectException(\RuntimeException::class);
        BackupCrypto::decryptFile($enc.'.cut', $plain.'.bad', $key);
    }

    public function test_a_failing_off_site_copy_alerts_hq_but_keeps_the_local_backup(): void
    {
        Storage::fake('local');
        config(['filesystems.backup_offsite_disk' => 'missing-disk']);
        $b = app(Backups::class)->run();
        $this->assertSame('ok', $b->status);
        $this->assertNull($b->offsite_path);
        $this->assertTrue(SecurityEvent::where('type', 'backup.offsite_failed')->exists());
    }
}
