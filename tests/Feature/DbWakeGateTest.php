<?php

namespace Tests\Feature;

use App\Models\StampRally;
use App\Models\User;
use App\Services\DbWakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DbWakeGateTest extends TestCase
{
    use RefreshDatabase;

    // The public participants endpoint is a gated path that even a
    // guest reaches the wake-up gate through (ServeGuestSnapshot lets
    // it through on purpose), so it exercises the gate end to end.
    private string $gatedPath;

    protected function setUp(): void
    {
        parent::setUp();

        $creator = User::create([
            'handle' => 'gate_creator',
            'name' => 'Gate Creator',
            'email' => 'gate-creator@example.com',
            'password' => 'password',
        ]);

        $rally = StampRally::create([
            'creator_id' => $creator->id,
            'title' => 'Gate Check Rally',
            'slug' => 'gate-check-rally',
            'completion_condition' => 'count',
            'required_locations_count' => 1,
            'visibility' => 'public',
        ]);

        $this->gatedPath = '/rallies/'.$rally->slug.'/participants';
    }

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

        $this->get($this->gatedPath)->assertOk();
    }

    public function test_flag_absent_and_probe_failing_serves_the_waiting_page(): void
    {
        $this->mock(DbWakeService::class, function ($mock) {
            $mock->shouldReceive('flagPresent')->andReturn(false);
            $mock->shouldReceive('probe')->andReturn(false);
        });

        $response = $this->get($this->gatedPath);

        $response->assertStatus(503);
        $response->assertSee('データベースを起動中です', false);
    }

    public function test_flag_absent_and_probe_succeeding_passes(): void
    {
        $this->mock(DbWakeService::class, function ($mock) {
            $mock->shouldReceive('flagPresent')->andReturn(false);
            $mock->shouldReceive('probe')->andReturn(true);
        });

        $this->get($this->gatedPath)->assertOk();
    }
}
