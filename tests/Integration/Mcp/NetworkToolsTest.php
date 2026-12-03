<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Permission;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\ListAllocationsTool;
use Pterodactyl\Mcp\Tools\CreateAllocationTool;
use Pterodactyl\Mcp\Tools\DeleteAllocationTool;
use Pterodactyl\Mcp\Tools\UpdateAllocationTool;
use Pterodactyl\Mcp\Tools\SetPrimaryAllocationTool;
use Pterodactyl\Services\Allocations\FindAssignableAllocationService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class NetworkToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testAllocationsCanBeListed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Allocation $allocation */
        $allocation = Allocation::factory()->forServer($server)->create(['notes' => 'extra']);

        $response = HydrodactylServer::actingAs($user)->tool(ListAllocationsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->has('allocations', 2)
                ->etc();
        });

        $response->assertSee([(string) $server->allocation_id, (string) $allocation->id]);
    }

    public function testAllocationCanBeCreated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Allocation $allocation */
        $allocation = Allocation::factory()->forServer($server)->create();

        $service = \Mockery::mock(FindAssignableAllocationService::class);
        $this->app->instance(FindAssignableAllocationService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)))
            ->andReturn($allocation);

        $response = HydrodactylServer::actingAs($user)->tool(CreateAllocationTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($allocation) {
            $json->where('allocation.id', $allocation->id)
                ->where('allocation.notes', $allocation->notes)
                ->etc();
        });
    }

    public function testAllocationNotesCanBeUpdated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Allocation $allocation */
        $allocation = Allocation::factory()->forServer($server)->create();

        $response = HydrodactylServer::actingAs($user)->tool(UpdateAllocationTool::class, [
            'server' => $server->uuid,
            'allocation_id' => $allocation->id,
            'notes' => 'public port',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($allocation) {
            $json->where('allocation.id', $allocation->id)
                ->where('allocation.notes', 'public port')
                ->etc();
        });

        $this->assertSame('public port', $allocation->refresh()->notes);
    }

    public function testPrimaryAllocationCanBeChanged(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Allocation $allocation */
        $allocation = Allocation::factory()->forServer($server)->create();

        $response = HydrodactylServer::actingAs($user)->tool(SetPrimaryAllocationTool::class, [
            'server' => $server->uuid,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($allocation) {
            $json->where('allocation.id', $allocation->id)
                ->where('allocation.is_primary', true)
                ->etc();
        });

        $this->assertSame($allocation->id, $server->refresh()->allocation_id);
    }

    public function testAllocationCanBeDeleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Allocation $allocation */
        $allocation = Allocation::factory()->forServer($server)->create();

        $response = HydrodactylServer::actingAs($user)->tool(DeleteAllocationTool::class, [
            'server' => $server->uuid,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($allocation) {
            $json->where('allocation_id', $allocation->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertNull($allocation->refresh()->server_id);
    }

    public function testSubuserWithoutAllocationPermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = HydrodactylServer::actingAs($user)->tool(ListAllocationsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['allocation.read']);
    }
}
