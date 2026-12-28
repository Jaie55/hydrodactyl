<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Location;
use Pterodactyl\Mcp\Tools\GetNodeTool;
use Pterodactyl\Mcp\Tools\ListNodesTool;
use Pterodactyl\Mcp\Tools\CreateNodeTool;
use Pterodactyl\Mcp\Tools\DeleteNodeTool;
use Pterodactyl\Mcp\Tools\UpdateNodeTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\ResetNodeTokenTool;
use Pterodactyl\Services\Nodes\NodeUpdateService;

class AdminNodeToolsTest extends McpTestCase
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

    public function testNodesCanBeListed(): void
    {
        $admin = $this->admin();
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $response = $this->callMcpTool($admin, ListNodesTool::class, [
            'search' => $node->name,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($node) {
            $json->where('total', 1)
                ->has('nodes', 1, fn (AssertableJson $json) => $json
                    ->where('id', $node->id)
                    ->where('name', $node->name)
                    ->etc())
                ->etc();
        });
    }

    public function testNodeCanBeRead(): void
    {
        $admin = $this->admin();
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $response = $this->callMcpTool($admin, GetNodeTool::class, [
            'node' => $node->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($node) {
            $json->where('node.id', $node->id)
                ->where('node.uuid', $node->uuid)
                ->etc();
        });
    }

    public function testNodeCanBeCreated(): void
    {
        $admin = $this->admin();
        $location = Location::factory()->create();

        $response = $this->callMcpTool($admin, CreateNodeTool::class, [
            'name' => 'Test Node',
            'location_id' => $location->id,
            'fqdn' => '127.0.0.1',
            'scheme' => 'http',
            'memory' => 2048,
            'disk' => 10240,
            'daemon_type' => 'wings',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('node.name', 'Test Node')
                ->where('node.daemon_type', 'wings')
                ->etc();
        });

        $this->assertDatabaseHas('nodes', [
            'name' => 'Test Node',
            'location_id' => $location->id,
            'fqdn' => '127.0.0.1',
        ]);
    }

    public function testNodeCanBeUpdated(): void
    {
        $admin = $this->admin();
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $service = \Mockery::mock(NodeUpdateService::class);
        $this->app->instance(NodeUpdateService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($node)), \Mockery::on(function (array $data) {
                return $data['name'] === 'Renamed Node' && $data['memory'] === 4096;
            }), false)
            ->andReturnUsing(function (Node $node) {
                $node->update(['name' => 'Renamed Node', 'memory' => 4096]);

                return $node;
            });

        $response = $this->callMcpTool($admin, UpdateNodeTool::class, [
            'node' => $node->id,
            'name' => 'Renamed Node',
            'memory' => 4096,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($node) {
            $json->where('node.id', $node->id)
                ->where('node.name', 'Renamed Node')
                ->etc();
        });

        $this->assertSame('Renamed Node', $node->refresh()->name);
    }

    public function testNodeCanBeDeleted(): void
    {
        $admin = $this->admin();
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $response = $this->callMcpTool($admin, DeleteNodeTool::class, [
            'node' => $node->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($node) {
            $json->where('node_id', $node->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('nodes', ['id' => $node->id]);
    }

    public function testRegularUserCannotCreateNodes(): void
    {
        $user = User::factory()->create();
        $location = Location::factory()->create();

        $response = $this->callMcpTool($user, CreateNodeTool::class, [
            'name' => 'Nope',
            'location_id' => $location->id,
            'fqdn' => '127.0.0.1',
            'scheme' => 'http',
            'memory' => 1024,
            'disk' => 1024,
        ]);

        $response->assertHasErrors(['root administrator']);
        $this->assertDatabaseMissing('nodes', ['name' => 'Nope']);
    }

    public function testNodeDaemonBaseCannotContainParentSegments(): void
    {
        $admin = $this->admin();
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $response = $this->callMcpTool($admin, UpdateNodeTool::class, [
            'node' => $node->id,
            'daemon_base' => '/var/lib/../volumes',
        ]);

        $response->assertHasErrors(['invalid']);
    }

    public function testNodeTokenCanBeResetThroughItsDestructiveTool(): void
    {
        $admin = $this->admin();
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $service = \Mockery::mock(NodeUpdateService::class);
        $this->app->instance(NodeUpdateService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($node)), [], true)
            ->andReturnUsing(function (Node $node) {
                $node->update(['daemon_token_id' => 'reset-token-id']);

                return $node;
            });

        $response = $this->callMcpTool($admin, ResetNodeTokenTool::class, [
            'node' => $node->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($node) {
            $json->where('node.id', $node->id)
                ->where('status', 'reset')
                ->etc();
        });

        $this->assertSame('reset-token-id', $node->refresh()->daemon_token_id);
    }
}
