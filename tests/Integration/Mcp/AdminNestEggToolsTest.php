<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Mcp\Tools\GetEggTool;
use Pterodactyl\Mcp\Tools\ListEggsTool;
use Pterodactyl\Mcp\Tools\CreateEggTool;
use Pterodactyl\Mcp\Tools\DeleteEggTool;
use Pterodactyl\Mcp\Tools\ListNestsTool;
use Pterodactyl\Mcp\Tools\UpdateEggTool;
use Pterodactyl\Mcp\Tools\CreateNestTool;
use Pterodactyl\Mcp\Tools\DeleteNestTool;
use Pterodactyl\Mcp\Tools\UpdateNestTool;
use Pterodactyl\Mcp\Tools\ListLocationsTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class AdminNestEggToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['root_admin' => true]);
    }

    private function egg(Nest $nest, array $attributes = []): Egg
    {
        /** @var Egg $egg */
        $egg = Egg::factory()->create(array_merge([
            'nest_id' => $nest->id,
            'author' => 'author@example.com',
            'docker_images' => ['java' => 'ghcr.io/pterodactyl/yolks:java_21'],
            'config_stop' => 'stop',
            'config_startup' => '{}',
            'config_logs' => '{}',
            'config_files' => '{}',
        ], $attributes));

        return $egg;
    }

    public function testLocationsCanBeListed(): void
    {
        $admin = $this->admin();
        $location = Location::factory()->create(['short' => 'loc1', 'long' => 'Location One']);

        $response = HydrodactylServer::actingAs($admin)->tool(ListLocationsTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($location) {
            $json->has('locations', 1, fn (AssertableJson $json) => $json
                ->where('id', $location->id)
                ->where('short', 'loc1')
                ->etc())
                ->etc();
        });
    }

    public function testNestsCanBeListed(): void
    {
        $admin = $this->admin();
        $nest = Nest::factory()->create(['name' => 'MCP Test Nest']);

        $response = HydrodactylServer::actingAs($admin)->tool(ListNestsTool::class, [
            'search' => 'MCP Test Nest',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($nest) {
            $json->has('nests', 1, fn (AssertableJson $json) => $json
                ->where('id', $nest->id)
                ->where('name', 'MCP Test Nest')
                ->etc())
                ->etc();
        });
    }

    public function testNestCanBeCreatedUpdatedAndDeleted(): void
    {
        $admin = $this->admin();

        $created = HydrodactylServer::actingAs($admin)->tool(CreateNestTool::class, [
            'name' => 'Test Nest',
            'description' => 'A nest',
        ]);

        $created->assertOk();
        $nest = Nest::query()->where('name', 'Test Nest')->firstOrFail();
        $this->assertSame('A nest', $nest->description);

        $updated = HydrodactylServer::actingAs($admin)->tool(UpdateNestTool::class, [
            'nest' => $nest->id,
            'name' => 'Renamed Nest',
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($nest) {
            $json->where('nest.id', $nest->id)
                ->where('nest.name', 'Renamed Nest')
                ->etc();
        });

        $deleted = HydrodactylServer::actingAs($admin)->tool(DeleteNestTool::class, [
            'nest' => $nest->id,
        ]);

        $deleted->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($nest) {
            $json->where('nest_id', $nest->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('nests', ['id' => $nest->id]);
    }

    public function testEggsCanBeListedAndReadWithVariables(): void
    {
        $admin = $this->admin();
        $nest = Nest::factory()->create();
        $egg = $this->egg($nest);

        EggVariable::factory()->create(['egg_id' => $egg->id, 'env_variable' => 'SERVER_JARFILE']);

        $listed = HydrodactylServer::actingAs($admin)->tool(ListEggsTool::class, [
            'nest_id' => $nest->id,
        ]);

        $listed->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($egg) {
            $json->where('total', 1)
                ->has('eggs', 1, fn (AssertableJson $json) => $json
                    ->where('id', $egg->id)
                    ->etc())
                ->etc();
        });

        $read = HydrodactylServer::actingAs($admin)->tool(GetEggTool::class, [
            'egg' => $egg->uuid,
        ]);

        $read->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('egg.variables.0.env_variable', 'SERVER_JARFILE')
                ->etc();
        });
    }

    public function testEggCanBeCreatedUpdatedAndDeleted(): void
    {
        $admin = $this->admin();
        $nest = Nest::factory()->create();

        $created = HydrodactylServer::actingAs($admin)->tool(CreateEggTool::class, [
            'nest_id' => $nest->id,
            'name' => 'Test Egg',
            'startup' => 'java -jar server.jar',
            'docker_images' => ['Java 21|ghcr.io/pterodactyl/yolks:java_21'],
            'config_stop' => 'stop',
            'config_startup' => '{}',
            'config_logs' => '{}',
            'config_files' => '{}',
        ]);

        $created->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('egg.name', 'Test Egg')
                ->where('egg.docker_images.Java 21', 'ghcr.io/pterodactyl/yolks:java_21')
                ->etc();
        });

        $egg = Egg::query()->where('name', 'Test Egg')->firstOrFail();

        $updated = HydrodactylServer::actingAs($admin)->tool(UpdateEggTool::class, [
            'egg' => $egg->id,
            'name' => 'Renamed Egg',
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($egg) {
            $json->where('egg.id', $egg->id)
                ->where('egg.name', 'Renamed Egg')
                ->etc();
        });

        $deleted = HydrodactylServer::actingAs($admin)->tool(DeleteEggTool::class, [
            'egg' => $egg->id,
        ]);

        $deleted->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($egg) {
            $json->where('egg_id', $egg->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('eggs', ['id' => $egg->id]);
    }
}
