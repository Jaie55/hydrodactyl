<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Location;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\CreateLocationTool;
use Pterodactyl\Mcp\Tools\DeleteLocationTool;
use Pterodactyl\Mcp\Tools\UpdateLocationTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class AdminLocationToolsTest extends ClientApiIntegrationTestCase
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

    public function testLocationCanBeCreated(): void
    {
        $admin = $this->admin();

        $response = HydrodactylServer::actingAs($admin)->tool(CreateLocationTool::class, [
            'short' => 'mcp-loc',
            'long' => 'MCP Location',
            'region_flag' => 'es',
            'region_name' => 'Spain',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('location.short', 'mcp-loc')
                ->where('location.region.flag', 'ES')
                ->etc();
        });

        $this->assertDatabaseHas('locations', ['short' => 'mcp-loc', 'region_flag' => 'ES']);
    }

    public function testLocationCanBeUpdated(): void
    {
        $admin = $this->admin();
        $location = Location::factory()->create(['short' => 'old-loc']);

        $response = HydrodactylServer::actingAs($admin)->tool(UpdateLocationTool::class, [
            'location' => $location->id,
            'short' => 'new-loc',
            'long' => 'New Name',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($location) {
            $json->where('location.id', $location->id)
                ->where('location.short', 'new-loc')
                ->where('location.long', 'New Name')
                ->etc();
        });
    }

    public function testLocationCanBeDeleted(): void
    {
        $admin = $this->admin();
        $location = Location::factory()->create();

        $response = HydrodactylServer::actingAs($admin)->tool(DeleteLocationTool::class, [
            'location' => $location->id,
        ]);

        $response->assertOk();
        $this->assertDatabaseMissing('locations', ['id' => $location->id]);
    }
}
