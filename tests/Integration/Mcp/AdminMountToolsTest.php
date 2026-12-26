<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Ramsey\Uuid\Uuid;
use Illuminate\Support\Str;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Location;
use Pterodactyl\Mcp\Tools\GetMountTool;
use Pterodactyl\Mcp\Tools\ListMountsTool;
use Pterodactyl\Mcp\Tools\CreateMountTool;
use Pterodactyl\Mcp\Tools\DeleteMountTool;
use Pterodactyl\Mcp\Tools\UpdateMountTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\UpdateMountTargetsTool;

class AdminMountToolsTest extends McpTestCase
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

    private function mount(array $attributes = []): Mount
    {
        return Mount::forceCreate(array_merge([
            'uuid' => Uuid::uuid4()->toString(),
            'name' => 'MCP Mount ' . Str::random(8),
            'description' => 'Test mount',
            'source' => '/var/lib/mcp-src',
            'target' => '/mnt/mcp-target',
            'read_only' => false,
            'user_mountable' => false,
        ], $attributes));
    }

    public function testMountsCanBeListedAndRead(): void
    {
        $admin = $this->admin();
        $mount = $this->mount();

        $listed = $this->callMcpTool($admin, ListMountsTool::class);

        $listed->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($mount) {
            $json->has('mounts', 1, fn (AssertableJson $json) => $json
                ->where('id', $mount->id)
                ->where('name', $mount->name)
                ->etc())
                ->etc();
        });

        $read = $this->callMcpTool($admin, GetMountTool::class, [
            'mount' => $mount->uuid,
        ]);

        $read->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($mount) {
            $json->where('mount.id', $mount->id)
                ->where('mount.target', '/mnt/mcp-target')
                ->etc();
        });
    }

    public function testMountCanBeCreatedUpdatedAndDeleted(): void
    {
        $admin = $this->admin();

        $created = $this->callMcpTool($admin, CreateMountTool::class, [
            'name' => 'Created Mount',
            'source' => '/var/lib/created-src',
            'target' => '/mnt/created-target',
        ]);

        $created->assertOk();
        $mount = Mount::query()->where('name', 'Created Mount')->firstOrFail();

        $updated = $this->callMcpTool($admin, UpdateMountTool::class, [
            'mount' => $mount->id,
            'name' => 'Renamed Mount',
            'read_only' => true,
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($mount) {
            $json->where('mount.id', $mount->id)
                ->where('mount.name', 'Renamed Mount')
                ->where('mount.read_only', true)
                ->etc();
        });

        $deleted = $this->callMcpTool($admin, DeleteMountTool::class, [
            'mount' => $mount->id,
        ]);

        $deleted->assertOk();
        $this->assertDatabaseMissing('mounts', ['id' => $mount->id]);
    }

    public function testMountTargetsCanBeUpdated(): void
    {
        $admin = $this->admin();
        $mount = $this->mount();
        $nest = Nest::factory()->create();
        $egg = Egg::factory()->create([
            'nest_id' => $nest->id,
            'author' => 'author@example.com',
            'docker_images' => ['java' => 'ghcr.io/pterodactyl/yolks:java_21'],
            'config_stop' => 'stop',
            'config_startup' => '{}',
            'config_logs' => '{}',
            'config_files' => '{}',
        ]);
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $response = $this->callMcpTool($admin, UpdateMountTargetsTool::class, [
            'mount' => $mount->id,
            'add_eggs' => [$egg->id],
            'add_nodes' => [$node->id],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($egg, $node) {
            $json->where('mount.eggs.0.id', $egg->id)
                ->where('mount.nodes.0.id', $node->id)
                ->etc();
        });

        $this->assertDatabaseHas('egg_mount', ['mount_id' => $mount->id, 'egg_id' => $egg->id]);
        $this->assertDatabaseHas('mount_node', ['mount_id' => $mount->id, 'node_id' => $node->id]);
    }

    public function testMountInUseCanBePreviewedButNotDeleted(): void
    {
        $admin = $this->admin();
        $mount = $this->mount();
        $server = $this->createServerModel();
        \Illuminate\Support\Facades\DB::table('mount_server')->insert([
            'server_id' => $server->id,
            'mount_id' => $mount->id,
        ]);

        $preview = $this->callMcpTool($admin, DeleteMountTool::class, [
            'mount' => $mount->id,
            'dry_run' => true,
        ]);

        $preview->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($mount) {
            $json->where('mount_id', $mount->id)
                ->where('servers_count', 1)
                ->where('status', 'would_delete')
                ->etc();
        });

        $response = $this->callMcpTool($admin, DeleteMountTool::class, [
            'mount' => $mount->id,
        ]);

        $response->assertHasErrors(['assigned']);
        $this->assertDatabaseHas('mounts', ['id' => $mount->id]);
    }
}
