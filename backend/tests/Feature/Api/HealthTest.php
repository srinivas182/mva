<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_api_reports_healthy_database_and_cache(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'api_version' => 'v1',
                'version' => '1.0.0', // Sprint 25E
                'checks' => ['database' => true, 'cache' => true],
            ]);
    }

    public function test_framework_liveness_route_is_available(): void
    {
        $this->get('/up')->assertOk();
    }
}
