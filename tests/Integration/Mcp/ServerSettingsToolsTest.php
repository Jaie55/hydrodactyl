<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\RenameServerTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\SetDockerImageTool;
use Pterodactyl\Mcp\Tools\ReinstallServerTool;
use Pterodactyl\Services\Servers\ReinstallServerService;

class ServerSettingsToolsTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testServerCanBeRenamed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, RenameServerTool::class, [
            'server' => $server->uuid,
            'name' => 'Renamed Server',
            'description' => 'New description',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->where('name', 'Renamed Server')
                ->where('description', 'New description')
                ->etc();
        });

        $this->assertSame('Renamed Server', $server->refresh()->name);
        $this->assertSame('New description', $server->description);
    }

    public function testServerCanBeReinstalled(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $service = \Mockery::mock(ReinstallServerService::class);
        $this->app->instance(ReinstallServerService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)));

        $response = $this->callMcpTool($user, ReinstallServerTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->where('status', 'accepted')
                ->etc();
        });
    }

    public function testDockerImageCanBeChanged(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $server->loadMissing('egg');

        $image = array_values($server->egg->docker_images)[0];

        $response = $this->callMcpTool($user, SetDockerImageTool::class, [
            'server' => $server->uuid,
            'docker_image' => $image,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $image) {
            $json->where('uuid', $server->uuid)
                ->where('docker_image', $image)
                ->etc();
        });

        $this->assertSame($image, $server->refresh()->image);
    }

    public function testUnknownDockerImageIsRejected(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, SetDockerImageTool::class, [
            'server' => $server->uuid,
            'docker_image' => 'not/allowed:latest',
        ]);

        $response->assertHasErrors(['Docker image']);
    }

    public function testSubuserWithoutRenamePermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, RenameServerTool::class, [
            'server' => $server->uuid,
            'name' => 'Nope',
        ]);

        $response->assertHasErrors(['settings.rename']);
    }

    public function testCachedIdempotentResponseRevalidatesPermissions(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_SETTINGS_RENAME]);

        $arguments = [
            'server' => $server->uuid,
            'name' => 'Renamed Once',
            'idempotency_key' => 'rename-once',
        ];

        $this->callMcpTool($user, RenameServerTool::class, $arguments)->assertOk();

        \Pterodactyl\Models\Subuser::query()
            ->where('user_id', $user->id)
            ->where('server_id', $server->id)
            ->update([
                'permissions' => json_encode([Permission::ACTION_FILE_READ, Permission::ACTION_WEBSOCKET_CONNECT]),
            ]);

        $response = $this->callMcpTool($user, RenameServerTool::class, $arguments);

        $response->assertHasErrors(['settings.rename']);
    }
}
