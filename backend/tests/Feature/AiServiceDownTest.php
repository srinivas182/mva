<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The portals keep working while the AI service is down or restarting. */
class AiServiceDownTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_load_when_the_ai_service_cannot_be_reached(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $admin = User::factory()->hqAdmin()->create();

        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->actingAs($admin)->get('/hq/media')->assertOk();
    }
}
