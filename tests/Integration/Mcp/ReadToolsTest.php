<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\ReadFileTool;
use Pterodactyl\Mcp\Tools\GetServerTool;
use Pterodactyl\Mcp\Tools\ListFilesTool;
use Pterodactyl\Mcp\Tools\ListServersTool;
use Pterodactyl\Mcp\Tools\GetServerLogsTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\GetServerContextTool;
use Pterodactyl\Mcp\Tools\GetServerStartupTool;
use Pterodactyl\Mcp\Tools\GetServerResourcesTool;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

class ReadToolsTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testListServersReturnsOnlyAccessibleServers(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $this->createServerModel();

        $response = $this->callMcpTool($user, ListServersTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('total', 1)
                ->where('limit', 50)
                ->where('offset', 0)
                ->has('servers', 1, fn (AssertableJson $json) => $json
                    ->where('uuid', $server->uuid)
                    ->where('name', $server->name)
                    ->etc());
        });
    }

    public function testSubuserWithoutPermissionCannotReadFiles(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, ReadFileTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
        ]);

        $response->assertHasErrors(['file.read-content']);
    }

    public function testToolErrorsUseTheConfiguredLocale(): void
    {
        app()->setLocale('es-ES');

        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, ReadFileTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
        ]);

        $response->assertHasErrors(['No tienes el permiso']);
    }

    public function testToolArgumentsAreValidatedAgainstTheSchema(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->callMcpTool($user, ListServersTool::class, ['limit' => 'not-a-number'])
            ->assertHasErrors(['limit field must be of type integer']);

        $this->callMcpTool($user, ListServersTool::class, ['unknown' => true])
            ->assertHasErrors(['unknown field is not a recognized argument']);
    }

    public function testServerContextAggregatesDetails(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Backup $backup */
        $backup = Backup::factory()->create(['server_id' => $server->id]);
        /** @var Schedule $schedule */
        $schedule = Schedule::factory()->create(['server_id' => $server->id]);

        $repository = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $repository);
        $repository->shouldReceive('setServer')->once()->andReturnSelf();
        $repository->shouldReceive('getDetails')->once()->andReturn([
            'state' => 'running',
            'utilization' => [
                'memory_bytes' => 1024,
                'cpu_absolute' => 12.5,
                'disk_bytes' => 2048,
                'network' => ['rx_bytes' => 10, 'tx_bytes' => 20],
                'uptime' => 300,
            ],
        ]);

        $response = $this->callMcpTool($user, GetServerContextTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $backup, $schedule) {
            $json->where('server.uuid', $server->uuid)
                ->where('server.is_owner', true)
                ->where('resources_available', true)
                ->where('resources.state', 'running')
                ->where('resources.memory_bytes', 1024)
                ->where('counts.backups', 1)
                ->where('counts.schedules', 1)
                ->where('backups.0.uuid', $backup->uuid)
                ->where('schedules.0.id', $schedule->id)
                ->etc();
        });
    }

    public function testServerContextHidesSectionsTheSubuserCannotRead(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        Backup::factory()->create(['server_id' => $server->id]);
        Schedule::factory()->create(['server_id' => $server->id]);

        $repository = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $repository);
        $repository->shouldReceive('setServer')->once()->andReturnSelf();
        $repository->shouldReceive('getDetails')->once()->andReturn([
            'state' => 'running',
            'utilization' => [
                'memory_bytes' => 1024,
                'cpu_absolute' => 12.5,
                'disk_bytes' => 2048,
                'network' => ['rx_bytes' => 10, 'tx_bytes' => 20],
                'uptime' => 300,
            ],
        ]);

        $response = $this->callMcpTool($user, GetServerContextTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('server.uuid', $server->uuid)
                ->where('resources_available', true)
                ->where('counts.backups', null)
                ->where('counts.schedules', null)
                ->where('counts.databases', null)
                ->where('counts.allocations', null)
                ->where('counts.subusers', null)
                ->has('backups', 0)
                ->has('schedules', 0)
                ->has('activity', 0)
                ->etc();
        });
    }

    public function testGetServerResourcesReturnsDaemonStats(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $repository);

        $repository->shouldReceive('setServer')
            ->once()
            ->with(\Mockery::on(fn (Server $value) => $value->is($server)))
            ->andReturnSelf();
        $repository->shouldReceive('getDetails')->once()->andReturn([
            'state' => 'running',
            'is_suspended' => false,
            'utilization' => [
                'memory_bytes' => 1024,
                'cpu_absolute' => 12.5,
                'disk_bytes' => 2048,
                'network' => ['rx_bytes' => 10, 'tx_bytes' => 20],
                'uptime' => 300,
            ],
        ]);

        $response = $this->callMcpTool($user, GetServerResourcesTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('current_state', 'running')
                ->where('resources.memory_bytes', 1024)
                ->where('resources.cpu_absolute', 12.5)
                ->where('resources.uptime', 300)
                ->etc();
        });
    }

    public function testListFilesReturnsDirectoryContents(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = \Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getDirectory')->once()->with('/')->andReturn([
            [
                'name' => 'server.properties',
                'size' => 128,
                'mode' => '0644',
                'mode_bits' => '644',
                'file' => true,
                'symlink' => false,
                'mime' => 'text/plain',
                'created' => '2026-01-01T00:00:00+00:00',
                'modified' => '2026-01-02T00:00:00+00:00',
            ],
            [
                'name' => 'plugins',
                'size' => 0,
                'mode' => '0755',
                'mode_bits' => '755',
                'file' => false,
                'symlink' => false,
                'mime' => 'inode/directory',
                'created' => '2026-01-01T00:00:00+00:00',
                'modified' => '2026-01-02T00:00:00+00:00',
            ],
        ]);

        $response = $this->callMcpTool($user, ListFilesTool::class, [
            'server' => $server->uuid,
            'directory' => '/',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('directory', '/')
                ->has('files', 2, fn (AssertableJson $json) => $json
                    ->where('name', 'server.properties')
                    ->where('is_file', true)
                    ->etc())
                ->etc();
        });
    }

    public function testReadFileReturnsContents(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = \Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getContent')
            ->once()
            ->with('/server.properties', config('pterodactyl.files.max_edit_size'))
            ->andReturn("motd=hello\n");

        $response = $this->callMcpTool($user, ReadFileTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('file', '/server.properties')
                ->where('content', "motd=hello\n")
                ->where('truncated', false)
                ->etc();
        });
    }

    public function testGetServerLogsReturnsNewestLogTail(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = \Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getDirectory')->once()->with('/logs')->andReturn([
            ['name' => 'old.log', 'file' => true, 'size' => 10, 'modified' => '2026-01-01T00:00:00+00:00'],
            ['name' => 'latest.log', 'file' => true, 'size' => 20, 'modified' => '2026-12-03T00:00:00+00:00'],
        ]);
        $repository->shouldReceive('getContent')
            ->once()
            ->with('/logs/latest.log', config('pterodactyl.files.max_edit_size'))
            ->andReturn("one\ntwo\nthree\n");

        $response = $this->callMcpTool($user, GetServerLogsTool::class, [
            'server' => $server->uuid,
            'lines' => 2,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('path', '/logs/latest.log')
                ->where('lines', 2)
                ->where('content', "two\nthree")
                ->where('truncated', false)
                ->etc();
        });
    }

    public function testGetServerHidesStartupValuesWithoutPermission(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);
        $server->forceFill(['startup' => 'java -jar {{SERVER_JARFILE}}'])->save();

        $response = $this->callMcpTool($user, GetServerTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertSee('[hidden]')->assertStructuredContent(function (AssertableJson $json) {
            $json->has('allocations', 0)->etc();
        });
    }

    public function testGetServerStartupReturnsVariables(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, GetServerStartupTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->has('variables')
                ->has('docker_images')
                ->etc();
        });
    }

    public function testResourcesAndContextRejectUnavailableServers(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $server->forceFill(['status' => Server::STATUS_SUSPENDED])->saveOrFail();

        $this->callMcpTool($user, GetServerResourcesTool::class, [
            'server' => $server->uuid,
        ])->assertHasErrors(['suspended']);

        $this->callMcpTool($user, GetServerContextTool::class, [
            'server' => $server->uuid,
        ])->assertHasErrors(['suspended']);
    }
}
