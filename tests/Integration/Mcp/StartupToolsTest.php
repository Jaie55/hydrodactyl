<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\SetEggTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\UpdateStartupCommandTool;
use Pterodactyl\Mcp\Tools\UpdateStartupVariableTool;
use Pterodactyl\Services\Servers\StartupCommandUpdateService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class StartupToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testStartupVariableCanBeUpdated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->tool(UpdateStartupVariableTool::class, [
            'server' => $server->uuid,
            'key' => 'SERVER_JARFILE',
            'value' => 'custom.jar',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('variable.env_variable', 'SERVER_JARFILE')
                ->where('variable.server_value', 'custom.jar')
                ->etc();
        });

        $variable = $server->refresh()->variables()->where('env_variable', 'SERVER_JARFILE')->firstOrFail();
        $this->assertSame('custom.jar', $variable->server_value);
    }

    public function testStartupCommandCanBeUpdated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $service = \Mockery::mock(StartupCommandUpdateService::class);
        $this->app->instance(StartupCommandUpdateService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), 'java -jar custom.jar')
            ->andReturn($server);

        $response = HydrodactylServer::actingAs($user)->tool(UpdateStartupCommandTool::class, [
            'server' => $server->uuid,
            'startup' => 'java -jar custom.jar',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->where('startup_command', 'java -jar custom.jar')
                ->etc();
        });
    }

    public function testEggCanBeChanged(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Egg $egg */
        $egg = Egg::query()
            ->where('nest_id', $server->nest_id)
            ->where('id', '!=', $server->egg_id)
            ->firstOrFail();

        $response = HydrodactylServer::actingAs($user)->tool(SetEggTool::class, [
            'server' => $server->uuid,
            'egg_id' => $egg->id,
            'nest_id' => $egg->nest_id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $egg) {
            $json->where('uuid', $server->uuid)
                ->where('egg_id', $egg->id)
                ->where('nest_id', $egg->nest_id)
                ->etc();
        });

        $this->assertSame($egg->id, $server->refresh()->egg_id);
    }

    public function testSubuserWithoutStartupPermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = HydrodactylServer::actingAs($user)->tool(UpdateStartupVariableTool::class, [
            'server' => $server->uuid,
            'key' => 'SERVER_JARFILE',
            'value' => 'nope.jar',
        ]);

        $response->assertHasErrors(['startup.update']);
    }
}
