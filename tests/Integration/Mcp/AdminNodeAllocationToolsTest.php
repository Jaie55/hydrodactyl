<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\ListNodeAllocationsTool;
use Pterodactyl\Mcp\Tools\DeleteNodeAllocationTool;
use Pterodactyl\Mcp\Tools\UpdateNodeAllocationTool;
use Pterodactyl\Mcp\Tools\CreateNodeAllocationsTool;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class AdminNodeAllocationToolsTest extends ClientApiIntegrationTestCase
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

    private function node(): Node
    {
        return Node::factory()->create(['location_id' => Location::factory()->create()->id]);
    }

    public function testNodeAllocationsCanBeListed(): void
    {
        $admin = $this->admin();
        $node = $this->node();
        $allocation = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => null]);

        $response = HydrodactylServer::actingAs($admin)->tool(ListNodeAllocationsTool::class, [
            'node' => $node->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($allocation) {
            $json->where('node_id', $allocation->node_id)
                ->where('total', 1)
                ->has('allocations', 1, fn (AssertableJson $json) => $json
                    ->where('id', $allocation->id)
                    ->etc())
                ->etc();
        });
    }

    public function testNodeAllocationsCanBeCreated(): void
    {
        $admin = $this->admin();
        $node = $this->node();

        $response = HydrodactylServer::actingAs($admin)->tool(CreateNodeAllocationsTool::class, [
            'node' => $node->id,
            'allocation_ip' => '127.0.0.1',
            'allocation_ports' => ['25565'],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($node) {
            $json->where('node_id', $node->id)
                ->where('status', 'created')
                ->etc();
        });

        $this->assertDatabaseHas('allocations', [
            'node_id' => $node->id,
            'ip' => '127.0.0.1',
            'port' => 25565,
        ]);
    }

    public function testNodeAllocationAliasCanBeUpdated(): void
    {
        $admin = $this->admin();
        $node = $this->node();
        $allocation = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => null]);

        $response = HydrodactylServer::actingAs($admin)->tool(UpdateNodeAllocationTool::class, [
            'node' => $node->id,
            'allocation_id' => $allocation->id,
            'alias' => 'MCP alias',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($allocation) {
            $json->where('allocation.id', $allocation->id)
                ->where('allocation.ip_alias', 'MCP alias')
                ->etc();
        });

        $this->assertSame('MCP alias', $allocation->refresh()->ip_alias);
    }

    public function testNodeAllocationCanBeDeleted(): void
    {
        $admin = $this->admin();
        $node = $this->node();
        $allocation = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => null]);

        $response = HydrodactylServer::actingAs($admin)->tool(DeleteNodeAllocationTool::class, [
            'node' => $node->id,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertOk();
        $this->assertDatabaseMissing('allocations', ['id' => $allocation->id]);
    }
}
