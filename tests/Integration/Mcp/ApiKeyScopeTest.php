<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Mcp\Tools\ListUsersTool;
use Pterodactyl\Mcp\Tools\DeleteFilesTool;
use Pterodactyl\Mcp\Tools\ListServersTool;
use Pterodactyl\Mcp\Tools\RenameServerTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class ApiKeyScopeTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function keyFor(User $user, ?array $scopes): ApiKey
    {
        /** @var ApiKey $key */
        $key = ApiKey::factory()->create([
            'user_id' => $user->id,
            'key_type' => ApiKey::TYPE_ACCOUNT,
            'mcp_scopes' => $scopes,
        ]);

        return $key;
    }

    public function testKeyWithoutScopesKeepsFullAccess(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $user->withAccessToken($this->keyFor($user, null));

        $response = HydrodactylServer::actingAs($user)->tool(ListUsersTool::class);

        $response->assertOk();
    }

    public function testReadScopeAllowsReadTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['read']));

        $response = HydrodactylServer::actingAs($user)->tool(ListServersTool::class);

        $response->assertOk();
    }

    public function testReadScopeBlocksWriteTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['read']));

        $response = HydrodactylServer::actingAs($user)->tool(RenameServerTool::class, [
            'server' => $server->uuid,
            'name' => 'Renamed',
        ]);

        $response->assertHasErrors(['write']);
        $this->assertNotSame('Renamed', $server->refresh()->name);
    }

    public function testWriteScopeAllowsWriteTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['write']));

        $response = HydrodactylServer::actingAs($user)->tool(RenameServerTool::class, [
            'server' => $server->uuid,
            'name' => 'Renamed By Scope',
        ]);

        $response->assertOk();
        $this->assertSame('Renamed By Scope', $server->refresh()->name);
    }

    public function testWriteScopeBlocksDestructiveTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['write']));

        $response = HydrodactylServer::actingAs($user)->tool(DeleteFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => ['server.properties'],
        ]);

        $response->assertHasErrors(['destructive']);
    }

    public function testDestructiveScopeAllowsDeleteTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['destructive']));

        $repository = \Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('deleteFiles')->once()->with('/', ['server.properties']);

        $response = HydrodactylServer::actingAs($user)->tool(DeleteFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => ['server.properties'],
        ]);

        $response->assertOk();
    }

    public function testReadScopeBlocksAdminTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $user->withAccessToken($this->keyFor($user, ['read']));

        $response = HydrodactylServer::actingAs($user)->tool(ListUsersTool::class);

        $response->assertHasErrors(['admin']);
    }

    public function testAdminScopeAllowsAdminTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $user->withAccessToken($this->keyFor($user, ['admin']));

        $response = HydrodactylServer::actingAs($user)->tool(ListUsersTool::class);

        $response->assertOk();
    }

    public function testAccountApiKeyStoresMcpScopes(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/client/account/api-keys', [
            'description' => 'MCP read key',
            'allowed_ips' => [],
            'mcp_scopes' => ['read'],
        ]);

        $response->assertOk()
            ->assertJsonPath('attributes.mcp_scopes', ['read']);

        /** @var ApiKey $key */
        $key = ApiKey::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame(['read'], $key->mcp_scopes);
    }
}
