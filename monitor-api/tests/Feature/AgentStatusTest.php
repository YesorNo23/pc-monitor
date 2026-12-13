<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AgentStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_agent_becomes_offline_after_two_report_intervals(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 09:25:00 UTC'));
        $admin = User::factory()->create(['is_admin' => true]);
        Agent::query()->create([
            'agent_id' => str_repeat('a', 32),
            'agent_name' => 'Stopped agent',
            'hostname' => 'stopped-pc',
            'platform' => 'windows',
            'interval_seconds' => 300,
            'last_reported_at' => now()->subSeconds(601),
        ]);

        $this->actingAs($admin)->getJson('/admin/api/agents')
            ->assertOk()
            ->assertJsonPath('data.0.online', false);

        $this->getJson('/admin/api/overview')
            ->assertOk()
            ->assertJsonPath('devices.online', 0)
            ->assertJsonPath('devices.offline', 1);
    }

    public function test_agent_within_two_report_intervals_remains_online(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 09:25:00 UTC'));
        $admin = User::factory()->create(['is_admin' => true]);
        Agent::query()->create([
            'agent_id' => str_repeat('b', 32),
            'agent_name' => 'Active agent',
            'hostname' => 'active-pc',
            'platform' => 'windows',
            'interval_seconds' => 300,
            'last_reported_at' => now()->subSeconds(599),
        ]);

        $this->actingAs($admin)->getJson('/admin/api/agents')
            ->assertOk()
            ->assertJsonPath('data.0.online', true);

        $this->getJson('/admin/api/overview')
            ->assertOk()
            ->assertJsonPath('devices.online', 1)
            ->assertJsonPath('devices.offline', 0);
    }
}
