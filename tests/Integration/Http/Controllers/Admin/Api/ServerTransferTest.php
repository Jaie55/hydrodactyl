<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Admin\Api;

use Mockery\MockInterface;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Lcobucci\JWT\Token\Plain;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Allocation;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Repositories\Eloquent\NodeRepository;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Repositories\Wings\DaemonTransferRepository;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;

class ServerTransferTest extends IntegrationTestCase
{
    public function testServerCanBeTransferredFromTheAdminApi(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['root_admin' => true]);

        /** @var Server $server */
        $server = $this->createServerModel();

        /** @var Node $targetNode */
        $targetNode = Node::factory()->create([
            'location_id' => $server->node->location_id,
            'memory' => 4096,
            'disk' => 40960,
        ]);

        /** @var Allocation $targetAllocation */
        $targetAllocation = Allocation::factory()->create(['node_id' => $targetNode->id]);

        $this->mock(NodeRepository::class, function (MockInterface $mock) use ($targetNode): void {
            $mock->shouldReceive('getNodeWithResourceUsage')
                ->once()
                ->with($targetNode->id)
                ->andReturn($targetNode);
        });

        $this->mock(AllocationRepositoryInterface::class, function (MockInterface $mock) use ($server, $targetNode, $targetAllocation): void {
            $mock->shouldReceive('getUnassignedAllocationIds')
                ->once()
                ->with($targetNode->id, [$targetAllocation->id])
                ->andReturn([$targetAllocation->id]);

            $mock->shouldReceive('updateWhereIn')
                ->once()
                ->with('id', [$targetAllocation->id], ['server_id' => $server->id]);
        });

        $this->mock(ConnectionInterface::class, function (MockInterface $mock): void {
            $mock->shouldReceive('transaction')
                ->once()
                ->andReturnUsing(fn (callable $callback) => $callback());
        });

        $this->mock(DaemonTransferRepository::class, function (MockInterface $mock) use ($server, $targetNode): void {
            $mock->shouldReceive('setServer')
                ->once()
                ->with(\Mockery::on(fn (Server $value) => $value->is($server)))
                ->andReturnSelf();

            $mock->shouldReceive('notify')
                ->once()
                ->with(\Mockery::on(fn (Node $value) => $value->is($targetNode)), \Mockery::type(Plain::class));
        });

        $this->actingAs($admin)
            ->postJson('/admin/api/servers/' . $server->id . '/manage/transfer', [
                'node_id' => $targetNode->id,
                'allocation_id' => $targetAllocation->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $server->id);

        $this->assertDatabaseHas('server_transfers', [
            'server_id' => $server->id,
            'old_node' => $server->node_id,
            'new_node' => $targetNode->id,
            'old_allocation' => $server->allocation_id,
            'new_allocation' => $targetAllocation->id,
        ]);
    }
}
