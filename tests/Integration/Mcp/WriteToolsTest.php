<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Mockery;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\WriteFileTool;
use Pterodactyl\Mcp\Tools\RenameFileTool;
use Pterodactyl\Mcp\Tools\DeleteFilesTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\CreateDirectoryTool;
use Pterodactyl\Mcp\Tools\SendPowerActionTool;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Pterodactyl\Mcp\Tools\SendConsoleCommandTool;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class WriteToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testPowerActionIsSentToTheDaemon(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = Mockery::mock(DaemonPowerRepository::class);
        $this->app->instance(DaemonPowerRepository::class, $repository);

        $repository->shouldReceive('setServer')
            ->once()
            ->with(Mockery::on(fn ($value) => $value->is($server)))
            ->andReturnSelf();
        $repository->shouldReceive('send')->once()->with('restart')->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(SendPowerActionTool::class, [
            'server' => $server->uuid,
            'signal' => 'restart',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->where('signal', 'restart')
                ->where('status', 'accepted')
                ->etc();
        });
    }

    public function testSubuserWithoutPowerPermissionCannotRestart(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_CONTROL_STOP]);

        $response = HydrodactylServer::actingAs($user)->tool(SendPowerActionTool::class, [
            'server' => $server->uuid,
            'signal' => 'restart',
        ]);

        $response->assertHasErrors(['control.restart']);
    }

    public function testInvalidPowerSignalIsRejected(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->tool(SendPowerActionTool::class, [
            'server' => $server->uuid,
            'signal' => 'explode',
        ]);

        $response->assertHasErrors(['Invalid power signal']);
    }

    public function testConsoleCommandIsSentToTheDaemon(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = Mockery::mock(DaemonCommandRepository::class);
        $this->app->instance(DaemonCommandRepository::class, $repository);

        $repository->shouldReceive('setServer')
            ->once()
            ->with(Mockery::on(fn ($value) => $value->is($server)))
            ->andReturnSelf();
        $repository->shouldReceive('send')->once()->with('say hello')->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(SendConsoleCommandTool::class, [
            'server' => $server->uuid,
            'command' => 'say hello',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->where('command', 'say hello')
                ->where('status', 'sent')
                ->etc();
        });
    }

    public function testFileCanBeWritten(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('putContent')
            ->once()
            ->with('/server.properties', "motd=hello\n")
            ->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(WriteFileTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
            'content' => "motd=hello\n",
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('file', '/server.properties')
                ->where('bytes', 11)
                ->where('status', 'written')
                ->etc();
        });
    }

    public function testDirectoryCanBeCreated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('createDirectory')
            ->once()
            ->with('plugins', '/')
            ->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(CreateDirectoryTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'name' => 'plugins',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('directory', '/')
                ->where('name', 'plugins')
                ->where('status', 'created')
                ->etc();
        });
    }

    public function testFileCanBeRenamed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('renameFiles')
            ->once()
            ->with('/', [['from' => 'server.properties', 'to' => 'server.properties.bak']])
            ->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(RenameFileTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'from' => 'server.properties',
            'to' => 'server.properties.bak',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('from', 'server.properties')
                ->where('to', 'server.properties.bak')
                ->where('status', 'renamed')
                ->etc();
        });
    }

    public function testFilesCanBeDeleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);

        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('deleteFiles')
            ->once()
            ->with('/', ['old.log', 'old.txt'])
            ->andReturn(new GuzzleResponse());

        $response = HydrodactylServer::actingAs($user)->tool(DeleteFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => ['old.log', 'old.txt'],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('files', ['old.log', 'old.txt'])
                ->where('status', 'deleted')
                ->etc();
        });
    }
}
