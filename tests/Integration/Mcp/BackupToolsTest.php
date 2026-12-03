<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\ListBackupsTool;
use Pterodactyl\Mcp\Tools\CreateBackupTool;
use Pterodactyl\Mcp\Tools\DeleteBackupTool;
use Pterodactyl\Mcp\Tools\RestoreBackupTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\DownloadBackupTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Pterodactyl\Mcp\Tools\ToggleBackupLockTool;
use Pterodactyl\Services\Elytra\ElytraJobService;
use Pterodactyl\Services\Backups\DownloadLinkService;
use Pterodactyl\Repositories\Wings\DaemonBackupRepository;
use Pterodactyl\Services\Backups\Wings\DeleteBackupService;
use Pterodactyl\Services\Backups\Wings\InitiateBackupService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class BackupToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function backupFor(int $serverId): Backup
    {
        /** @var Backup $backup */
        $backup = Backup::factory()->create(['server_id' => $serverId]);

        return $backup;
    }

    public function testBackupsCanBeListed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $backup = $this->backupFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(ListBackupsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $backup) {
            $json->where('uuid', $server->uuid)
                ->has('backups', 1, fn (AssertableJson $json) => $json
                    ->where('uuid', $backup->uuid)
                    ->etc())
                ->etc();
        });
    }

    public function testBackupCanBeCreated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $backup = $this->backupFor($server->id);

        $service = \Mockery::mock(InitiateBackupService::class);
        $this->app->instance(InitiateBackupService::class, $service);
        $service->shouldReceive('setIgnoredFiles')->once()->with([])->andReturnSelf();
        $service->shouldReceive('setIsLocked')->once()->with(false)->andReturnSelf();
        $service->shouldReceive('handle')->once()->andReturn($backup);

        $response = HydrodactylServer::actingAs($user)->tool(CreateBackupTool::class, [
            'server' => $server->uuid,
            'name' => 'Nightly',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($backup) {
            $json->where('backup.uuid', $backup->uuid)
                ->etc();
        });
    }

    public function testElytraBackupIsSubmittedAsAJob(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $server->node->update(['daemonType' => 'elytra']);

        $jobs = \Mockery::mock(ElytraJobService::class);
        $this->app->instance(ElytraJobService::class, $jobs);
        $jobs->shouldReceive('submitJob')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), 'backup_create', \Mockery::type('array'), \Mockery::on(fn ($value) => $value->is($user)))
            ->andReturn(['job_id' => 'job-123', 'status' => 'submitted']);

        $response = HydrodactylServer::actingAs($user)->tool(CreateBackupTool::class, [
            'server' => $server->uuid,
            'name' => 'Nightly',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('job.job_id', 'job-123')
                ->etc();
        });
    }

    public function testBackupCanBeDeleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $backup = $this->backupFor($server->id);

        $service = \Mockery::mock(DeleteBackupService::class);
        $this->app->instance(DeleteBackupService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($backup)));

        $response = HydrodactylServer::actingAs($user)->tool(DeleteBackupTool::class, [
            'server' => $server->uuid,
            'backup_uuid' => $backup->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($backup) {
            $json->where('backup_uuid', $backup->uuid)
                ->where('status', 'deleted')
                ->etc();
        });
    }

    public function testBackupCanBeRestored(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $backup = $this->backupFor($server->id);

        $repository = \Mockery::mock(DaemonBackupRepository::class);
        $this->app->instance(DaemonBackupRepository::class, $repository);

        $repository->shouldReceive('setServer')->once()->andReturnSelf();
        $repository->shouldReceive('restore')->once()->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(RestoreBackupTool::class, [
            'server' => $server->uuid,
            'backup_uuid' => $backup->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($backup) {
            $json->where('backup_uuid', $backup->uuid)
                ->where('status', 'accepted')
                ->etc();
        });

        $this->assertSame(Server::STATUS_RESTORING_BACKUP, $server->refresh()->status);
    }

    public function testBackupDownloadUrlCanBeRead(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $backup = $this->backupFor($server->id);

        $downloads = \Mockery::mock(DownloadLinkService::class);
        $this->app->instance(DownloadLinkService::class, $downloads);
        $downloads->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($backup)), \Mockery::on(fn ($value) => $value->is($user)))
            ->andReturn('https://example.test/backup');

        $response = HydrodactylServer::actingAs($user)->tool(DownloadBackupTool::class, [
            'server' => $server->uuid,
            'backup_uuid' => $backup->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('url', 'https://example.test/backup')
                ->etc();
        });
    }

    public function testBackupLockCanBeToggled(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $backup = $this->backupFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(ToggleBackupLockTool::class, [
            'server' => $server->uuid,
            'backup_uuid' => $backup->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($backup) {
            $json->where('backup.uuid', $backup->uuid)
                ->where('backup.is_locked', true)
                ->etc();
        });

        $this->assertTrue($backup->refresh()->is_locked);
    }

    public function testSubuserWithoutBackupPermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = HydrodactylServer::actingAs($user)->tool(ListBackupsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['backup.read']);
    }
}
