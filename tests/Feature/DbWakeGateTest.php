<?php

namespace Tests\Feature;

use App\Services\DbWakeService;
use Tests\TestCase;

class DbWakeGateTest extends TestCase
{
    // The public participants endpoint is a gated path that even a
    // guest reaches the wake-up gate through (ServeGuestSnapshot lets
    // it through on purpose), so it exercises the gate without any
    // login fixtures. An unknown rally slug answers 404 once the
    // request is past the gate.
    private const GATED_PATH = '/rallies/no-such-rally/participants';

    public function test_flag_present_passes_without_extending_the_flag(): void
    {
        $this->mock(DbWakeService::class, function ($mock) {
            $mock->shouldReceive('flagPresent')->andReturn(true);
            // The flag must expire one TTL after the last successful
            // probe. Extending it on unverified traffic once let it
            // outlive the paused cluster, and a real login request
            // then hung on the database connection instead of getting
            // the waiting page (2026-12-29 incident).
            $mock->shouldNotReceive('markAwake');
            $mock->shouldNotReceive('probe');
        });

        $this->get(self::GATED_PATH)->assertNotFound();
    }

    public function test_flag_absent_and_probe_failing_serves_the_waiting_page(): void
    {
        $this->mock(DbWakeService::class, function ($mock) {
            $mock->shouldReceive('flagPresent')->andReturn(false);
            $mock->shouldReceive('probe')->andReturn(false);
        });

        $response = $this->get(self::GATED_PATH);

        $response->assertStatus(503);
        $response->assertSee('データベースを起動中です', false);
    }

    public function test_flag_absent_and_probe_succeeding_passes(): void
    {
        $this->mock(DbWakeService::class, function ($mock) {
            $mock->shouldReceive('flagPresent')->andReturn(false);
            $mock->shouldReceive('probe')->andReturn(true);
        });

        $this->get(self::GATED_PATH)->assertNotFound();
    }
}
