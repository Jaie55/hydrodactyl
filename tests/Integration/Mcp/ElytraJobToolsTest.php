<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Contracts\Elytra\Job;
use Pterodactyl\Mcp\Tools\GetElytraJobTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\ListElytraJobsTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\CancelElytraJobTool;
use Pterodactyl\Services\Elytra\ElytraJobService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class ElytraJobToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function elytraServer(): array
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $server->node->update(['daemonType' => 'elytra']);

        return [$user, $server];
    }

    private function handler(): Job
    {
        $handler = \Mockery::mock(Job::class);
        $handler->shouldReceive('getRequiredPermissions')->andReturn([]);

        return $handler;
    }

    public function testElytraJobsCanBeListed(): void
    {
        [$user, $server] = $this->elytraServer();

        $service = \Mockery::mock(ElytraJobService::class);
        $this->app->instance(ElytraJobService::class, $service);
        $service->shouldReceive('listJobs')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), null, null)
            ->andReturn([
                ['job_id' => 'job-1', 'type' => 'backup_create', 'status' => 'running'],
            ]);

        $response = HydrodactylServer::actingAs($user)->tool(ListElytraJobsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->has('jobs', 1, fn (AssertableJson $json) => $json
                ->where('job_id', 'job-1')
                ->etc())
                ->etc();
        });
    }

    public function testElytraJobCanBeRead(): void
    {
        [$user, $server] = $this->elytraServer();

        $service = \Mockery::mock(ElytraJobService::class);
        $this->app->instance(ElytraJobService::class, $service);
        $service->shouldReceive('getJobStatus')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), 'job-1')
            ->andReturn(['job_id' => 'job-1', 'type' => 'backup_create', 'status' => 'running']);
        $service->shouldReceive('getJobHandler')->once()->with('backup_create')->andReturn($this->handler());

        $response = HydrodactylServer::actingAs($user)->tool(GetElytraJobTool::class, [
            'server' => $server->uuid,
            'job_id' => 'job-1',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('job.job_id', 'job-1')
                ->where('job.status', 'running')
                ->etc();
        });
    }

    public function testElytraJobCanBeCancelled(): void
    {
        [$user, $server] = $this->elytraServer();

        $service = \Mockery::mock(ElytraJobService::class);
        $this->app->instance(ElytraJobService::class, $service);
        $service->shouldReceive('getJobStatus')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), 'job-1')
            ->andReturn(['job_id' => 'job-1', 'type' => 'backup_create', 'status' => 'running']);
        $service->shouldReceive('getJobHandler')->once()->with('backup_create')->andReturn($this->handler());
        $service->shouldReceive('cancelJob')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), 'job-1')
            ->andReturn(['job_id' => 'job-1', 'status' => 'cancelled']);

        $response = HydrodactylServer::actingAs($user)->tool(CancelElytraJobTool::class, [
            'server' => $server->uuid,
            'job_id' => 'job-1',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('job.job_id', 'job-1')
                ->where('job.status', 'cancelled')
                ->etc();
        });
    }

    public function testElytraJobsAreRejectedOnOtherDaemons(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->tool(ListElytraJobsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['Elytra']);
    }
}
