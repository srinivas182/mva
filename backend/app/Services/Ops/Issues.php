<?php

namespace App\Services\Ops;

use App\Jobs\ForwardIssue;
use App\Models\Issue;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Sprint 15A: every server error, app crash, slow screen and failed sync becomes an issue,
 * grouped by what it is (not by who hit it), so HQ sees the problem once with a count.
 * Personal details are removed before anything is stored or sent.
 */
class Issues
{
    public const SOURCES = ['server', 'app', 'web'];

    public const KINDS = ['error', 'crash', 'slow', 'sync'];

    /** Removes phone numbers, emails, long numbers and tokens from text. */
    public static function scrub(?string $text, int $max = 4000): ?string
    {
        if ($text === null) {
            return null;
        }
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = preg_replace('/(\+?91[\s-]?)?[6-9]\d{9}\b/', '[phone]', $text);
        $text = preg_replace('/\b(Bearer\s+)?[A-Za-z0-9|_-]{32,}\b/', '[token]', $text);
        $text = preg_replace('/\b\d{11,}\b/', '[number]', $text);

        return mb_substr($text, 0, $max);
    }

    /** The same problem twice gives the same fingerprint: numbers and ids are ignored. */
    public static function fingerprint(string ...$parts): string
    {
        $norm = array_map(fn ($p) => preg_replace(['/\d+/', '/\s+/'], ['#', ' '], mb_strtolower(trim($p))), $parts);

        return hash('sha256', implode('|', $norm));
    }

    public function record(string $source, string $kind, string $title, ?string $detail = null, array $context = [], ?string $release = null, ?string $groupBy = null): ?Issue
    {
        $title = (string) self::scrub($title, 300);
        $detail = self::scrub($detail);
        $context = array_map(fn ($v) => is_string($v) ? self::scrub($v, 300) : $v, $context);
        $fp = self::fingerprint($source, $kind, $groupBy ?? $title);
        $now = now();
        $issue = Issue::query()->where('fingerprint', $fp)->first();
        if ($issue) {
            $ms = $context['ms'] ?? null;
            $prev = $issue->context ?? [];
            if ($ms !== null) { // slow screens keep their last 50 timings for the median
                $context['samples'] = array_slice([...($prev['samples'] ?? []), (int) $ms], -50);
            }
            $issue->fill([
                'count' => $issue->count + 1, 'last_seen_at' => $now, 'context' => array_merge($prev, $context),
                'release' => $release ?? $issue->release,
                'resolved_at' => null, 'resolved_by' => null, // it came back
            ])->save();
        } else {
            if (isset($context['ms'])) {
                $context['samples'] = [(int) $context['ms']];
            }
            $issue = Issue::query()->create([
                'fingerprint' => $fp, 'source' => $source, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'context' => $context,
                'count' => 1, 'first_seen_at' => $now, 'last_seen_at' => $now, 'release' => $release,
            ]);
        }
        // To Sentry when first seen, then at most once an hour per issue (the free plan has a monthly quota).
        if ($issue->kind !== 'slow' && (! $issue->sent_at || $issue->sent_at->lt($now->copy()->subHour())) && app(Sentry::class)->enabled()) {
            $issue->update(['sent_at' => $now]);
            ForwardIssue::dispatch($issue->id);
        }

        return $issue;
    }

    /** From Laravel's exception handler. Never throws: a broken reporter must not hide the first error. */
    public function fromException(Throwable $e): void
    {
        static $busy = false;
        if ($busy) {
            return;
        }
        $busy = true;
        try {
            if (! Schema::hasTable('issues')) {
                return;
            }
            $frame = collect($e->getTrace())->first(fn ($f) => isset($f['file']) && str_contains($f['file'], DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR));
            $where = $frame ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $frame['file']).':'.$frame['line'] : str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine();
            $request = app()->runningInConsole() ? null : request();
            $this->record(
                'server', 'error', class_basename($e).': '.$e->getMessage(),
                implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 12)),
                array_filter(['type' => class_basename($e), 'where' => $where, 'route' => $request?->route()?->getName(), 'method' => $request?->method(), 'path' => $request ? '/'.ltrim($request->path(), '/') : null, 'console' => app()->runningInConsole() ?: null]),
                (string) config('app.version', ''),
                class_basename($e).'|'.$where,
            );
        } catch (Throwable) {
            // Nothing more to do: Laravel still writes the original error to its log.
        } finally {
            $busy = false;
        }
    }

    /**
     * Reports sent by the app (crash, error, slow screen, failed sync).
     *
     * @param  array<int, array<string, mixed>>  $reports
     */
    public function fromClient(array $reports, string $platform, ?string $release): int
    {
        $n = 0;
        foreach ($reports as $r) {
            $source = $platform === 'web' ? 'web' : 'app';
            $kind = $r['kind'];
            $screen = $r['screen'] ?? null;
            $title = $kind === 'slow' ? "Slow screen: {$screen}" : ($kind === 'sync' ? 'Offline item could not be sent: '.($r['message'] ?? '') : (string) ($r['message'] ?? 'Unknown error'));
            $stack = $r['stack'] ?? null;
            $firstFrame = $stack ? (string) collect(explode("\n", $stack))->first(fn ($l) => trim($l) !== '' && ! str_contains($l, $r['message'] ?? "\0")) : '';
            $this->record($source, $kind, $title, $stack, array_filter([
                'screen' => $screen, 'platform' => $platform, 'ms' => $r['ms'] ?? null, 'device' => $r['device'] ?? null, 'type' => $kind === 'crash' ? 'Crash' : null,
            ], fn ($v) => $v !== null), $release, $kind === 'slow' ? "slow|{$screen}" : $title.'|'.$firstFrame);
            $n++;
        }

        return $n;
    }

    /** For the health page: open issues, newest first, with medians for slow screens. */
    public function open(int $limit = 50): array
    {
        return Issue::query()->whereNull('resolved_at')->orderByDesc('last_seen_at')->limit($limit)->get()
            ->map(function (Issue $i) {
                $samples = collect($i->context['samples'] ?? [])->sort()->values();

                return [
                    'id' => $i->id, 'source' => $i->source, 'kind' => $i->kind, 'title' => $i->title, 'count' => $i->count,
                    'first_seen' => $i->first_seen_at->toIso8601String(), 'last_seen' => $i->last_seen_at->toIso8601String(),
                    'where' => $i->context['where'] ?? $i->context['screen'] ?? $i->context['route'] ?? null,
                    'platform' => $i->context['platform'] ?? null, 'release' => $i->release,
                    'median_ms' => $samples->isNotEmpty() ? (int) $samples[intdiv($samples->count(), 2)] : null,
                    'detail' => $i->detail, 'in_sentry' => (bool) $i->sentry_event_id,
                ];
            })->all();
    }
}
