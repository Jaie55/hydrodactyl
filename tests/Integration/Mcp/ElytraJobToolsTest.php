<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Elytra\Job;
use Pterodactyl\Mcp\Tools\GetElytraJobTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\ListElytraJobsTool;
use Pterodactyl\Mcp\Tools\CancelElytraJobTool;
use Pterodactyl\Services\Elytra\ElytraJobService;

class ElytraJobToolsTest extends McpTestCase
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
        $service->shouldReceive('getJobHandler')->once()->with('backup_create')->andReturn($this->handler());

        $response = $this->callMcpTool($user, ListElytraJobsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->has('jobs', 1, fn (AssertableJson $json) => $json
                ->where('job_id', 'job-1')
                ->etc())
                ->etc();
        });
    }

    public function testSubuserWithoutBackupPermissionCannotListElytraJobs(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);
        $server->node->update(['daemonType' => 'elytra']);

        $service = \Mockery::mock(ElytraJobService::class);
        $this->app->instance(ElytraJobService::class, $service);
        $service->shouldReceive('listJobs')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), null, null)
            ->andReturn([
                ['job_id' => 'job-1', 'type' => 'backup_create', 'status' => 'running'],
            ]);

        $handler = \Mockery::mock(Job::class);
        $handler->shouldReceive('getRequiredPermissions')
            ->once()
            ->with('index', 'backup_create')
            ->andReturn([Permission::ACTION_BACKUP_READ]);
        $service->shouldReceive('getJobHandler')->once()->with('backup_create')->andReturn($handler);

        $response = $this->callMcpTool($user, ListElytraJobsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['backup.read']);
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

        $response = $this->callMcpTool($user, GetElytraJobTool::class, [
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

        $response = $this->callMcpTool($user, CancelElytraJobTool::class, [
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

        $response = $this->callMcpTool($user, ListElytraJobsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['Elytra']);
    }

    public function testElytraJobsRejectSuspendedServers(): void
    {
        [$user, $server] = $this->elytraServer();
        $server->forceFill(['status' => \Pterodactyl\Models\Server::STATUS_SUSPENDED])->saveOrFail();

        $this->callMcpTool($user, ListElytraJobsTool::class, [
            'server' => $server->uuid,
        ])->assertHasErrors(['suspended']);

        $this->callMcpTool($user, GetElytraJobTool::class, [
            'server' => $server->uuid,
            'job_id' => 'job-1',
        ])->assertHasErrors(['suspended']);
    }
}
