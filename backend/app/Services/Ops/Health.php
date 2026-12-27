<?php

namespace App\Services\Ops;

use App\Models\Backup;
use App\Models\Issue;
use App\Models\SecurityEvent;
use App\Services\Security\MalwareScanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Sprint 15A: HQ → System health. Each check says ok, warn or down, with a plain sentence
 * on what it means and what to do.
 */
class Health
{
    public const HEARTBEAT = 'ops.scheduler_heartbeat';

    public function checks(): array
    {
        return [
            $this->scheduler(), $this->queue(), $this->aiService(), $this->disk(), $this->backup(), $this->issues(), $this->security(), $this->scanner(),
        ];
    }

    /** Sprint 26C: the upload malware scanner. */
    private function scanner(): array
    {
        $s = app(MalwareScanner::class);
        if (! $s->enabled()) {
            return $this->row('scanner', 'Upload scanner', 'warn', 'Not switched on (CLAMAV_ENABLED). Uploads are checked for type and size only.');
        }

        return $s->ping()
            ? $this->row('scanner', 'Upload scanner', 'ok', 'ClamAV is answering; every upload is scanned.')
            : $this->row('scanner', 'Upload scanner', 'down', 'ClamAV is not answering, so uploads are paused. Check the clamav container.');
    }

    /** Sprint 26A: security alerts in the last day. */
    private function security(): array
    {
        if (! Schema::hasTable('security_events')) {
            return $this->row('security', 'Security', 'ok', 'No alerts.');
        }
        $n = SecurityEvent::query()->where('severity', 'alert')->where('created_at', '>=', now()->subDay())->count();

        return $n === 0
            ? $this->row('security', 'Security', 'ok', 'No alerts in the last 24 hours.')
            : $this->row('security', 'Security', 'warn', "{$n} security alert".($n === 1 ? '' : 's').' in the last 24 hours. See HQ → Security.');
    }

    private function row(string $key, string $title, string $state, string $message): array
    {
        return compact('key', 'title', 'state', 'message');
    }

    private function scheduler(): array
    {
        $at = Cache::get(self::HEARTBEAT);
        if (! $at) {
            return $this->row('scheduler', 'Scheduled jobs', 'down', 'No heartbeat yet. Tips, replanning and backups run from the scheduler: check that "php artisan schedule:work" (or the cron entry) is running.');
        }
        $mins = (int) now()->diffInMinutes($at, true);

        return $mins <= 5
            ? $this->row('scheduler', 'Scheduled jobs', 'ok', "Running (last heartbeat {$mins} min ago).")
            : $this->row('scheduler', 'Scheduled jobs', 'down', "Last heartbeat {$mins} min ago. Tips and backups are not running.");
    }

    private function queue(): array
    {
        $waiting = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : null;
        $oldest = Schema::hasTable('jobs') ? DB::table('jobs')->min('created_at') : null;
        $failed = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count() : 0;
        $driver = (string) config('queue.default');
        $age = $oldest ? (int) round((time() - (int) $oldest) / 60) : 0;
        $state = $failed > 20 || $age > 30 ? 'down' : ($failed > 0 || $age > 10 ? 'warn' : 'ok');
        $msg = ($driver === 'database' ? "{$waiting} jobs waiting".($age ? ", oldest {$age} min" : '').'. ' : "Queue: {$driver}. ")
            ."{$failed} failed in the last 24 hours.";

        return $this->row('queue', 'Background jobs', $state, $msg.($state !== 'ok' ? ' Check the queue worker is running; failed jobs can be retried with "php artisan queue:retry all".' : ''));
    }

    private function aiService(): array
    {
        $url = rtrim((string) config('services.ai_media.url'), '/');
        if ($url === '') {
            return $this->row('ai', 'AI and media service', 'warn', 'No address set (AI_MEDIA_URL).');
        }
        try {
            $ok = Http::timeout(3)->get($url.'/health')->successful();
        } catch (Throwable) {
            $ok = false;
        }

        return $ok
            ? $this->row('ai', 'AI and media service', 'ok', 'Answering.')
            : $this->row('ai', 'AI and media service', 'down', 'Not answering. Lesson builds, OMR reading and contribution checks wait until it is back.');
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if (! $free || ! $total) {
            return $this->row('disk', 'Server disk', 'warn', 'Could not read the free space.');
        }
        $pct = (int) round(100 * $free / $total);
        $gb = round($free / 1073741824, 1);

        return $this->row('disk', 'Server disk', $pct < 10 ? 'down' : ($pct < 20 ? 'warn' : 'ok'), "{$gb} GB free ({$pct}%).");
    }

    private function backup(): array
    {
        $last = Backup::query()->where('status', 'ok')->latest('id')->first();
        $drill = Backup::query()->whereNotNull('verified_at')->latest('verified_at')->first();
        if (! $last) {
            return $this->row('backup', 'Backups', 'down', 'No backup yet. Run one from this page or check the scheduler.');
        }
        $hours = (int) now()->diffInHours($last->created_at, true);
        $state = $hours > 30 ? 'down' : 'ok';
        $msg = "Last backup {$hours} h ago (".round($last->size / 1048576, 1).' MB).';
        if (! $drill) {
            return $this->row('backup', 'Backups', 'warn', $msg.' No restore drill yet.');
        }
        $days = (int) now()->diffInDays($drill->verified_at, true);
        if (! $drill->verify_ok) {
            return $this->row('backup', 'Backups', 'down', $msg." The last restore drill failed: {$drill->verify_note}");
        }

        return $this->row('backup', 'Backups', $days > 8 ? 'warn' : $state, $msg." Restore drill passed {$days} days ago.");
    }

    private function issues(): array
    {
        $day = Issue::query()->whereNull('resolved_at')->where('last_seen_at', '>=', now()->subDay());
        $crashes = (clone $day)->whereIn('kind', ['error', 'crash'])->sum('count');
        $open = Issue::query()->whereNull('resolved_at')->whereIn('kind', ['error', 'crash'])->count();
        $sentry = app(Sentry::class)->enabled() ? ' Also sent to Sentry.' : ' Sentry is not connected (optional, HQ → Integrations).';

        return $this->row('issues', 'Errors and crashes', $crashes > 50 ? 'down' : ($open > 0 ? 'warn' : 'ok'), "{$open} open; {$crashes} times in the last 24 hours.".$sentry);
    }
}
