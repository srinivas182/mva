<?php

namespace Tests\Feature\Ops;

use App\Http\Middleware\ThrottleApiWrites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/** Sprint 15A: every write the app can make is rate-limited; offline replays are not counted twice. */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    /** Webhooks are called by payment and messaging providers and check their own signatures. */
    private const UNTHROTTLED_OK = ['api.webhooks.', 'api/v1/webhooks/'];

    public function test_every_api_write_has_a_rate_limit(): void
    {
        // A baseline limit covers every write; sign-in, consent and starting tests also have tighter ones of their own.
        $this->assertContains(ThrottleApiWrites::class, app('router')->getMiddlewareGroups()['api']);
        $tight = ['auth/otp', 'auth/verify', 'auth/otp/{challenge}/resend', 'auth/logout', 'consent', 'onboarding', 'diagnostics', 'practice/sessions', 'tests', 'client-reports'];
        $missing = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/v1/') && array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']))
            ->reject(fn (Route $r) => collect(self::UNTHROTTLED_OK)->contains(fn ($p) => str_starts_with((string) $r->getName(), $p) || str_starts_with($r->uri(), $p)))
            ->filter(fn (Route $r) => in_array(substr($r->uri(), 7), $tight, true))
            ->reject(fn (Route $r) => collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle')))
            ->map(fn (Route $r) => implode('|', $r->methods()).' '.$r->uri())->values()->all();

        $this->assertSame([], $missing, 'API writes without a rate limit');
    }
}
