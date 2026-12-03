<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\RenameServerTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\SetDockerImageTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\ReinstallServerTool;
use Pterodactyl\Services\Servers\ReinstallServerService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class ServerSettingsToolsTest extends ClientApiIntegrationTestCase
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

        $response = HydrodactylServer::actingAs($user)->tool(RenameServerTool::class, [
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

        $response = HydrodactylServer::actingAs($user)->tool(ReinstallServerTool::class, [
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

        $response = HydrodactylServer::actingAs($user)->tool(SetDockerImageTool::class, [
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

        $response = HydrodactylServer::actingAs($user)->tool(SetDockerImageTool::class, [
            'server' => $server->uuid,
            'docker_image' => 'not/allowed:latest',
        ]);

        $response->assertHasErrors(['Docker image']);
    }

    public function testSubuserWithoutRenamePermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = HydrodactylServer::actingAs($user)->tool(RenameServerTool::class, [
            'server' => $server->uuid,
            'name' => 'Nope',
        ]);

        $response->assertHasErrors(['settings.rename']);
    }
}
