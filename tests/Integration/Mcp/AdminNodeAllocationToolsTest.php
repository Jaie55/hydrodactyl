<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\ListNodeAllocationsTool;
use Pterodactyl\Mcp\Tools\DeleteNodeAllocationTool;
use Pterodactyl\Mcp\Tools\UpdateNodeAllocationTool;
use Pterodactyl\Mcp\Tools\CreateNodeAllocationsTool;

class AdminNodeAllocationToolsTest extends McpTestCase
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

        $response = $this->callMcpTool($admin, ListNodeAllocationsTool::class, [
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

        $response = $this->callMcpTool($admin, CreateNodeAllocationsTool::class, [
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

        $response = $this->callMcpTool($admin, UpdateNodeAllocationTool::class, [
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

        $response = $this->callMcpTool($admin, DeleteNodeAllocationTool::class, [
            'node' => $node->id,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertOk();
        $this->assertDatabaseMissing('allocations', ['id' => $allocation->id]);
    }

    public function testAssignedAllocationIsRejectedEvenOnDryRun(): void
    {
        $admin = $this->admin();
        $node = $this->node();
        $server = $this->createServerModel(['node_id' => $node->id]);
        $allocation = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => $server->id]);

        $response = $this->callMcpTool($admin, DeleteNodeAllocationTool::class, [
            'node' => $node->id,
            'allocation_id' => $allocation->id,
            'dry_run' => true,
        ]);

        $response->assertHasErrors(['assigned']);
        $this->assertDatabaseHas('allocations', ['id' => $allocation->id]);
    }

    public function testZeroAliasIsPreserved(): void
    {
        $admin = $this->admin();
        $node = $this->node();
        $allocation = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => null]);

        $response = $this->callMcpTool($admin, UpdateNodeAllocationTool::class, [
            'node' => $node->id,
            'allocation_id' => $allocation->id,
            'alias' => '0',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('allocation.ip_alias', '0')->etc();
        });
        $this->assertSame('0', $allocation->refresh()->ip_alias);
    }

    public function testDuplicateAllocationsAreReportedAsSkipped(): void
    {
        $admin = $this->admin();
        $node = $this->node();

        $first = $this->callMcpTool($admin, CreateNodeAllocationsTool::class, [
            'node' => $node->id,
            'allocation_ip' => '127.0.0.1',
            'allocation_ports' => ['25565'],
            'idempotency_key' => 'alloc-once',
        ]);

        // Use a fresh key so the duplicate call actually reaches the service.
        $second = $this->callMcpTool($admin, CreateNodeAllocationsTool::class, [
            'node' => $node->id,
            'allocation_ip' => '127.0.0.1',
            'allocation_ports' => ['25565', '25566'],
            'idempotency_key' => 'alloc-twice',
        ]);

        $first->assertOk();
        $second->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('created', 1)
                ->where('skipped', 1)
                ->etc();
        });

        $this->assertDatabaseHas('allocations', ['node_id' => $node->id, 'ip' => '127.0.0.1', 'port' => 25565]);
        $this->assertDatabaseHas('allocations', ['node_id' => $node->id, 'ip' => '127.0.0.1', 'port' => 25566]);
    }
}
