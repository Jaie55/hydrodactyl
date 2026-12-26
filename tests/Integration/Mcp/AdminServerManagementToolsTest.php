<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\ServerTransfer;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\TransferServerTool;
use Pterodactyl\Mcp\Tools\UpdateServerBuildTool;
use Pterodactyl\Mcp\Tools\SetServerSuspensionTool;
use Pterodactyl\Mcp\Tools\UpdateServerDetailsTool;
use Pterodactyl\Services\Servers\SuspensionService;
use Pterodactyl\Services\Servers\ServerTransferService;
use Pterodactyl\Services\Servers\BuildModificationService;
use Pterodactyl\Services\Servers\DetailsModificationService;

class AdminServerManagementToolsTest extends McpTestCase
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

    public function testServerBuildCanBeUpdated(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();
        $allocation = Allocation::factory()->create(['node_id' => $server->node_id, 'server_id' => null]);

        $service = \Mockery::mock(BuildModificationService::class);
        $this->app->instance(BuildModificationService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), \Mockery::on(function (array $data) use ($allocation) {
                return $data['memory'] === 4096
                    && $data['cpu'] === 200
                    && $data['add_allocations'] === [$allocation->id];
            }))
            ->andReturnUsing(function (Server $server) {
                $server->update(['memory' => 4096, 'cpu' => 200]);

                return $server;
            });

        $response = $this->callMcpTool($admin, UpdateServerBuildTool::class, [
            'server' => $server->uuid,
            'memory' => 4096,
            'cpu' => 200,
            'add_allocations' => [$allocation->id],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('server.uuid', $server->uuid)
                ->where('server.limits.memory', 4096)
                ->etc();
        });
    }

    public function testServerDetailsCanBeUpdated(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();
        $owner = User::factory()->create();

        $service = \Mockery::mock(DetailsModificationService::class);
        $this->app->instance(DetailsModificationService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), \Mockery::on(function (array $data) use ($owner) {
                return $data['owner_id'] === $owner->id && $data['name'] === 'Renamed By Admin';
            }))
            ->andReturnUsing(function (Server $server, array $data) {
                $server->update($data);

                return $server;
            });

        $response = $this->callMcpTool($admin, UpdateServerDetailsTool::class, [
            'server' => $server->uuid,
            'owner_id' => $owner->id,
            'name' => 'Renamed By Admin',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $owner) {
            $json->where('server.uuid', $server->uuid)
                ->where('server.owner.id', $owner->id)
                ->where('server.name', 'Renamed By Admin')
                ->etc();
        });
    }

    public function testServerCanBeSuspended(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();

        $service = \Mockery::mock(SuspensionService::class);
        $this->app->instance(SuspensionService::class, $service);
        $service->shouldReceive('toggle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), 'suspend')
            ->andReturnUsing(function (Server $server) {
                $server->update(['status' => Server::STATUS_SUSPENDED]);
            });

        $response = $this->callMcpTool($admin, SetServerSuspensionTool::class, [
            'server' => $server->uuid,
            'action' => 'suspend',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('server.uuid', $server->uuid)
                ->where('server.is_suspended', true)
                ->etc();
        });
    }

    public function testServerCanBeTransferred(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();
        $location = Location::factory()->create();
        $target = Node::factory()->create(['location_id' => $location->id]);
        $allocation = Allocation::factory()->create(['node_id' => $target->id, 'server_id' => null]);

        $service = \Mockery::mock(ServerTransferService::class);
        $this->app->instance(ServerTransferService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(
                \Mockery::on(fn ($value) => $value->is($server)),
                $target->id,
                $allocation->id,
                []
            )
            ->andReturnUsing(function (Server $server) use ($target, $allocation) {
                $transfer = new ServerTransfer();
                $transfer->id = 99;
                $transfer->server_id = $server->id;
                $transfer->old_node = $server->node_id;
                $transfer->new_node = $target->id;
                $transfer->old_allocation = $server->allocation_id;
                $transfer->new_allocation = $allocation->id;
                $transfer->created_at = now();

                return $transfer;
            });

        $response = $this->callMcpTool($admin, TransferServerTool::class, [
            'server' => $server->uuid,
            'node_id' => $target->id,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($target, $allocation) {
            $json->where('transfer.id', 99)
                ->where('transfer.new_node', $target->id)
                ->where('transfer.new_allocation', $allocation->id)
                ->etc();
        });
    }

    public function testServerCannotBeTransferredToItsCurrentNode(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();
        $allocation = Allocation::factory()->create(['node_id' => $server->node_id, 'server_id' => null]);

        $service = \Mockery::mock(ServerTransferService::class);
        $this->app->instance(ServerTransferService::class, $service);
        $service->shouldNotReceive('handle');

        $response = $this->callMcpTool($admin, TransferServerTool::class, [
            'server' => $server->uuid,
            'node_id' => $server->node_id,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertHasErrors(['already on the selected node']);
    }

    public function testBuildAllocationMustBelongToTheServerNode(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();
        $otherNode = Node::factory()->create(['location_id' => Location::factory()->create()->id]);
        $allocation = Allocation::factory()->create(['node_id' => $otherNode->id, 'server_id' => $server->id]);

        $service = \Mockery::mock(BuildModificationService::class);
        $this->app->instance(BuildModificationService::class, $service);
        $service->shouldNotReceive('handle');

        $response = $this->callMcpTool($admin, UpdateServerBuildTool::class, [
            'server' => $server->uuid,
            'allocation_id' => $allocation->id,
        ]);

        $response->assertHasErrors(['allocation id']);
    }
}
