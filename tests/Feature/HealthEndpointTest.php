<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_health_endpoint_returns_200_and_healthy_database_check(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure([
                'status',
                'timestamp',
                'checks' => [
                    'database' => [
                        'ok',
                        'latency_ms',
                    ],
                ],
            ])
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.ok', true);

        $this->assertIsString($response->json('timestamp'));
        $this->assertNotEmpty($response->json('timestamp'));
        $this->assertIsNumeric($response->json('checks.database.latency_ms'));
        $this->assertGreaterThanOrEqual(0, $response->json('checks.database.latency_ms'));
        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_health_endpoint_returns_503_when_database_check_fails(): void
    {
        DB::partialMock()
            ->shouldReceive('select')
            ->once()
            ->with('SELECT 1')
            ->andThrow(new RuntimeException('Simulated database connection failure'));

        $response = $this->getJson('/api/health');

        $response->assertStatus(503)
            ->assertJsonStructure([
                'status',
                'timestamp',
                'checks' => [
                    'database' => [
                        'ok',
                        'latency_ms',
                    ],
                ],
            ])
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database.ok', false);

        $this->assertIsString($response->json('timestamp'));
        $this->assertIsNumeric($response->json('checks.database.latency_ms'));
        $this->assertGreaterThanOrEqual(0, $response->json('checks.database.latency_ms'));
    }
}
