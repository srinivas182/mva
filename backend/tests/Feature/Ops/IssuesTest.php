<?php

namespace Tests\Feature\Ops;

use App\Models\Integration;
use App\Models\Issue;
use App\Models\User;
use App\Services\Ops\Issues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Sprint 15A: errors, crashes, slow screens and failed syncs become grouped, scrubbed issues; Sentry is optional. */
class IssuesTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_errors_are_grouped_scrubbed_and_shown_to_hq(): void
    {
        Route::get('/boom/{n}', fn ($n) => throw new RuntimeException("Payment for +91 9876543210 (asha@example.com) failed on order {$n}"))->middleware('web');
        $this->get('/boom/12')->assertStatus(500);
        $this->get('/boom/13')->assertStatus(500);

        $issue = Issue::query()->sole();
        $this->assertSame(2, $issue->count);
        $this->assertSame('server', $issue->source);
        $this->assertStringNotContainsString('9876543210', $issue->title.$issue->detail);
        $this->assertStringNotContainsString('asha@example.com', $issue->title.$issue->detail);
        $this->assertStringContainsString('[phone]', $issue->title);

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/system')->assertOk()->assertInertia(fn ($p) => $p->component('hq/system')->has('issues', 1)->has('checks', 6));
        $this->post("/hq/system/issues/{$issue->id}/resolve")->assertRedirect();
        $this->assertNotNull($issue->fresh()->resolved_at);
        $this->get('/boom/14');
        $this->assertNull($issue->fresh()->resolved_at); // it came back, so it reopens
    }

    public function test_the_app_reports_crashes_and_slow_screens_without_signing_in(): void
    {
        $crash = ['kind' => 'crash', 'message' => "TypeError: Cannot read property 'id' of undefined", 'stack' => "TypeError: Cannot read property 'id' of undefined\n at Home (home.tsx:120)", 'screen' => 'home'];
        $this->postJson('/api/v1/client-reports', ['platform' => 'android', 'app_version' => '1.0.3', 'device' => 'low', 'reports' => [
            $crash, $crash, ['kind' => 'slow', 'screen' => 'lesson', 'ms' => 4200], ['kind' => 'slow', 'screen' => 'lesson', 'ms' => 6100],
            ['kind' => 'sync', 'message' => 'practice', 'screen' => 'outbox'],
        ]])->assertOk()->assertJsonPath('received', 5);

        $this->assertSame(2, Issue::query()->where('kind', 'crash')->sole()->count);
        $slow = Issue::query()->where('kind', 'slow')->sole();
        $this->assertSame([4200, 6100], $slow->context['samples']);
        $this->assertSame('1.0.3', $slow->release);
        $this->assertSame(1, Issue::query()->where('kind', 'sync')->count());
        $this->postJson('/api/v1/client-reports', ['platform' => 'android', 'reports' => [['kind' => 'nope']]])->assertStatus(422);
    }

    public function test_issues_go_to_sentry_once_connected_at_most_hourly(): void
    {
        Http::fake(['https://o1.ingest.sentry.io/*' => Http::response(['id' => 'x'])]);
        $issues = app(Issues::class);
        $issues->record('server', 'error', 'Before Sentry');
        Http::assertNothingSent();

        Integration::query()->create(['kind' => Integration::KIND_MONITORING, 'provider' => 'sentry', 'is_active' => true,
            'credentials' => ['api_key' => 'https://abc123def@o1.ingest.sentry.io/4507']]);
        $issues->record('server', 'error', 'Database down', groupBy: 'db');
        $issues->record('server', 'error', 'Database down', groupBy: 'db');
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://o1.ingest.sentry.io/api/4507/envelope/'
            && str_contains($r->header('X-Sentry-Auth')[0], 'sentry_key=abc123def') && str_contains($r->body(), 'Database down'));
        $this->assertNotNull(Issue::query()->where('title', 'Database down')->sole()->sentry_event_id);

        $this->travel(61)->minutes();
        $issues->record('server', 'error', 'Database down', groupBy: 'db');
        Http::assertSentCount(2);
        $issues->record('app', 'slow', 'Slow screen: home', context: ['ms' => 3000], groupBy: 'slow|home');
        Http::assertSentCount(2); // slow screens stay in MVA only
    }

    public function test_hq_connects_sentry_on_integrations_with_a_test_event(): void
    {
        Http::fake(['https://o1.ingest.sentry.io/*' => Http::response(['id' => 'x'])]);
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post('/hq/integrations', ['service' => 'monitoring:sentry', 'api_key' => 'https://abc123def@o1.ingest.sentry.io/4507', 'environment' => 'production'])
            ->assertSessionHas('success');
        $this->assertTrue(Integration::query()->where('kind', 'monitoring')->sole()->last_check_ok);
        $this->post('/hq/integrations', ['service' => 'monitoring:sentry', 'api_key' => 'not a dsn'])->assertSessionHas('error');
    }
}
