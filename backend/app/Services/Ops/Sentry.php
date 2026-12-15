<?php

namespace App\Services\Ops;

use App\Models\Integration;
use App\Models\Issue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sprint 15A: sends issues to Sentry when HQ has entered a DSN in HQ → Integrations
 * (decided 15 Dec 2026). Sentry's free Developer plan has a monthly error quota, so each
 * issue is sent when first seen and then at most once an hour, with its running count.
 * Only the scrubbed title, stack lines and context are sent: never names, phones or answers.
 */
class Sentry
{
    public const KIND = 'monitoring';

    /** @return array{key: string, url: string}|null */
    public function target(?Integration $i = null): ?array
    {
        $i ??= Integration::active(self::KIND);
        $dsn = $i?->credentials['api_key'] ?? null;
        if (! $dsn || ! preg_match('#^(https?)://([a-f0-9]+)(?::[^@]*)?@([^/]+)(/.*)?/([0-9]+)$#i', trim($dsn), $m)) {
            return null;
        }

        return ['key' => $m[2], 'url' => "{$m[1]}://{$m[3]}".($m[4] ?? '')."/api/{$m[5]}/envelope/"];
    }

    public function enabled(): bool
    {
        return $this->target() !== null;
    }

    public function event(Issue $issue): array
    {
        $ctx = $issue->context ?? [];

        return array_filter([
            'event_id' => str_replace('-', '', (string) Str::uuid()),
            'timestamp' => now()->toIso8601String(),
            'platform' => $issue->source === 'server' ? 'php' : 'javascript',
            'level' => in_array($issue->kind, ['error', 'crash'], true) ? 'error' : 'warning',
            'logger' => 'mva.'.$issue->source,
            'environment' => (string) ($this->integration()?->settings['environment'] ?? app()->environment()),
            'release' => $issue->release,
            'fingerprint' => [$issue->fingerprint],
            'exception' => ['values' => [['type' => $ctx['type'] ?? ucfirst($issue->kind), 'value' => $issue->title]]],
            'tags' => array_filter(['source' => $issue->source, 'kind' => $issue->kind, 'platform' => $ctx['platform'] ?? null, 'screen' => $ctx['screen'] ?? null, 'route' => $ctx['route'] ?? null]),
            'extra' => ['count' => $issue->count, 'detail' => $issue->detail, 'context' => $ctx],
        ]);
    }

    /** Sends one event; returns the event id or null. */
    public function send(Issue $issue, ?Integration $i = null): ?string
    {
        $t = $this->target($i);
        if (! $t) {
            return null;
        }
        $event = $this->event($issue);
        $body = json_encode(['event_id' => $event['event_id'], 'sent_at' => now()->toIso8601String()])."\n"
            .json_encode(['type' => 'event'])."\n".json_encode($event);
        $r = Http::timeout(10)->withHeaders([
            'Content-Type' => 'application/x-sentry-envelope',
            'X-Sentry-Auth' => "Sentry sentry_version=7, sentry_key={$t['key']}, sentry_client=mva/1.0",
        ])->withBody($body, 'application/x-sentry-envelope')->post($t['url']);

        return $r->successful() ? $event['event_id'] : null;
    }

    /** For the Integrations page: send a test event. */
    public function test(Integration $i): array
    {
        if (! $this->target($i)) {
            return ['ok' => false, 'message' => 'That does not look like a Sentry DSN (https://key@host/project-id).'];
        }
        $probe = new Issue(['fingerprint' => 'mva-test', 'source' => 'server', 'kind' => 'error', 'title' => 'MVA test event from HQ → Integrations', 'count' => 1]);

        return $this->send($probe, $i)
            ? ['ok' => true, 'message' => 'Connected. A test event is in your Sentry project.']
            : ['ok' => false, 'message' => 'Sentry did not accept the test event. Check the DSN.'];
    }

    private function integration(): ?Integration
    {
        return Integration::active(self::KIND);
    }
}
