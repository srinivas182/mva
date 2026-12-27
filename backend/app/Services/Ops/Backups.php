<?php

namespace App\Services\Ops;

use App\Models\Backup;
use App\Services\Security\SecurityEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Sprint 15A: database backups MVA makes itself, on top of the managed database's own daily
 * backups, and a restore drill that proves a backup can be read back.
 *
 * PostgreSQL: pg_dump (custom format); the drill lists the archive with pg_restore and checks
 * every table is in it. SQLite (local and tests): VACUUM INTO; the drill opens the copy, runs an
 * integrity check and compares row counts with those taken at backup time.
 * Uploads live in the storage bucket with versioning; see docs/setup/backup-and-restore.md.
 * Sprint 26D: encrypted with BACKUP_KEY and copied off-site (BACKUP_OFFSITE_DISK); pruning only ever
 * deletes the on-site copies, the off-site store expires its own copies after its lock period.
 */
class Backups
{
    public function disk(): string
    {
        return (string) config('filesystems.backup_disk', 'local');
    }

    /** Row counts of every table, taken just before the backup. */
    public function counts(): array
    {
        $tables = collect(DB::connection()->getSchemaBuilder()->getTableListing())
            ->map(fn ($t) => str_contains($t, '.') ? substr($t, strrpos($t, '.') + 1) : $t)
            ->reject(fn ($t) => in_array($t, ['migrations_lock', 'sqlite_sequence'], true))->sort()->values();

        return $tables->mapWithKeys(fn ($t) => [$t => (int) DB::table($t)->count()])->all();
    }

    public function run(): Backup
    {
        $driver = DB::connection()->getDriverName();
        $name = 'backups/mva-'.now()->utc()->format('Ymd-His').($driver === 'pgsql' ? '.dump' : '.sqlite');
        $tmp = tempnam(sys_get_temp_dir(), 'mva-backup-');
        @unlink($tmp);
        try {
            $counts = $this->counts();
            match ($driver) {
                'pgsql' => $this->pgDump($tmp),
                'sqlite' => DB::statement('VACUUM INTO ?', [$tmp]),
                default => throw new RuntimeException("Backups are not set up for {$driver}."),
            };
            // Sprint 26D: encrypted with BACKUP_KEY before it leaves the server.
            $key = BackupCrypto::key();
            if ($key) {
                BackupCrypto::encryptFile($tmp, $tmp.'.enc', $key);
                rename($tmp.'.enc', $tmp);
                $name .= '.enc';
            }
            $size = filesize($tmp);
            $sha = hash_file('sha256', $tmp);
            $stream = fopen($tmp, 'rb');
            Storage::disk($this->disk())->put($name, $stream);
            is_resource($stream) && fclose($stream);
            $offsite = $this->offsite($tmp, $name);

            return Backup::query()->create(['driver' => $driver, 'disk' => $this->disk(), 'path' => $name, 'size' => $size, 'sha256' => $sha, 'tables' => $counts, 'status' => 'ok',
                'encrypted' => (bool) $key, 'offsite_disk' => $offsite ? config('filesystems.backup_offsite_disk') : null, 'offsite_path' => $offsite]);
        } catch (Throwable $e) {
            return Backup::query()->create(['driver' => $driver, 'disk' => $this->disk(), 'path' => $name, 'status' => 'failed', 'note' => mb_substr($e->getMessage(), 0, 500)]);
        } finally {
            @unlink($tmp);
        }
    }

    /** The restore drill: download the backup, check it is unchanged, read it back. */
    public function verify(Backup $b): Backup
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mva-verify-');
        try {
            if ($b->status !== 'ok') {
                throw new RuntimeException('This backup failed when it was made.');
            }
            $in = Storage::disk($b->disk)->readStream($b->path);
            if (! $in) {
                throw new RuntimeException('The backup file is missing.');
            }
            $out = fopen($tmp, 'wb');
            stream_copy_to_stream($in, $out);
            fclose($out);
            fclose($in);
            if (hash_file('sha256', $tmp) !== $b->sha256) {
                throw new RuntimeException('The file has changed since it was made (checksum does not match).');
            }
            if ($b->encrypted) { // Sprint 26D: the drill also proves the key opens it
                $key = BackupCrypto::key() ?? throw new RuntimeException('BACKUP_KEY is not set, so this encrypted backup cannot be opened.');
                BackupCrypto::decryptFile($tmp, $tmp.'.plain', $key);
                rename($tmp.'.plain', $tmp);
            }
            $note = $b->driver === 'pgsql' ? $this->verifyPg($tmp, array_keys($b->tables ?? [])) : $this->verifySqlite($tmp, $b->tables ?? []);
            $b->update(['verified_at' => now(), 'verify_ok' => true, 'verify_note' => $note]);
        } catch (Throwable $e) {
            $b->update(['verified_at' => now(), 'verify_ok' => false, 'verify_note' => mb_substr($e->getMessage(), 0, 500)]);
        } finally {
            @unlink($tmp);
        }

        return $b->fresh();
    }

    /**
     * Sprint 26D: a second copy in a separate account whose bucket keeps every object for a fixed time
     * (S3 Object Lock, compliance mode). Ransomware, or anyone with this server's keys, cannot delete it.
     */
    private function offsite(string $file, string $name): ?string
    {
        $disk = (string) config('filesystems.backup_offsite_disk');
        if ($disk === '') {
            return null;
        }
        try {
            $stream = fopen($file, 'rb');
            Storage::disk($disk)->put($name, $stream);
            is_resource($stream) && fclose($stream);

            return $name;
        } catch (Throwable $e) {
            report($e);
            app(SecurityEvents::class)->record('backup.offsite_failed', 'alert', null, null, ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return null;
        }
    }

    /** Keeps the newest 14 backups and the newest one of each of the last 8 weeks. */
    public function prune(): int
    {
        $all = Backup::query()->orderByDesc('id')->get();
        $keep = $all->take(14)->pluck('id')
            ->merge($all->groupBy(fn (Backup $b) => $b->created_at->format('o-W'))->take(8)->map(fn ($g) => $g->first()->id))->unique();
        $gone = 0;
        foreach ($all->reject(fn (Backup $b) => $keep->contains($b->id)) as $b) {
            Storage::disk($b->disk)->delete($b->path);
            $b->delete();
            $gone++;
        }

        return $gone;
    }

    private function pgDump(string $file): void
    {
        $c = config('database.connections.pgsql');
        $p = new Process(['pg_dump', '--format=custom', '--no-owner', '--no-privileges', '-h', $c['host'], '-p', (string) $c['port'], '-U', $c['username'], '-f', $file, $c['database']],
            null, ['PGPASSWORD' => (string) $c['password']], null, 1800);
        $p->mustRun();
    }

    private function verifyPg(string $file, array $tables): string
    {
        $p = new Process(['pg_restore', '--list', $file], null, null, null, 300);
        $p->mustRun();
        $listed = collect(explode("\n", $p->getOutput()))->filter(fn ($l) => str_contains($l, ' TABLE DATA '))
            ->map(fn ($l) => preg_split('/\s+/', trim($l))[5] ?? null)->filter()->values();
        $missing = collect($tables)->diff($listed);
        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Tables missing from the backup: '.$missing->take(10)->implode(', '));
        }

        return 'Archive readable; all '.count($tables).' tables present.';
    }

    private function verifySqlite(string $file, array $counts): string
    {
        $pdo = new PDO('sqlite:'.$file);
        $check = $pdo->query('PRAGMA integrity_check')->fetchColumn();
        if ($check !== 'ok') {
            throw new RuntimeException("Integrity check: {$check}");
        }
        $wrong = [];
        foreach ($counts as $table => $n) {
            $have = (int) $pdo->query('SELECT COUNT(*) FROM "'.str_replace('"', '', $table).'"')->fetchColumn();
            if ($have !== (int) $n) {
                $wrong[] = "{$table} ({$have} of {$n})";
            }
        }
        if ($wrong) {
            throw new RuntimeException('Row counts differ: '.implode(', ', array_slice($wrong, 0, 10)));
        }

        return 'Restored copy passed the integrity check; row counts match for all '.count($counts).' tables.';
    }
}
