<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Mcp\Tools\ListUsersTool;
use Pterodactyl\Mcp\Tools\DeleteFilesTool;
use Pterodactyl\Mcp\Tools\ListServersTool;
use Pterodactyl\Mcp\Tools\RenameServerTool;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

class ApiKeyScopeTest extends McpTestCase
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

    public function testLegacyKeyWithoutScopesIsDenied(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $key = $this->keyFor($user, ['read']);
        \Illuminate\Support\Facades\DB::table('api_keys')->where('id', $key->id)->update(['mcp_scopes' => null]);
        $key->refresh();
        $user->withAccessToken($key);

        $response = $this->callMcpTool($user, ListServersTool::class);

        $response->assertHasErrors(['read']);
    }

    public function testExplicitNullScopesAreRejected(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/client/account/api-keys', [
            'description' => 'Legacy null key',
            'allowed_ips' => [],
            'mcp_scopes' => null,
        ])->assertStatus(422);

        $this->assertSame(0, ApiKey::query()->where('user_id', $user->id)->count());
    }

    public function testReadScopeAllowsReadTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['read']));

        $response = $this->callMcpTool($user, ListServersTool::class);

        $response->assertOk();
    }

    public function testReadScopeBlocksWriteTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['read']));

        $response = $this->callMcpTool($user, RenameServerTool::class, [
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

        $response = $this->callMcpTool($user, RenameServerTool::class, [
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

        $response = $this->callMcpTool($user, DeleteFilesTool::class, [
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

        $response = $this->callMcpTool($user, DeleteFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => ['server.properties'],
        ]);

        $response->assertOk();
    }

    public function testDestructiveAnnotationsRequireDestructiveScope(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $user->withAccessToken($this->keyFor($user, ['write']));

        $response = $this->callMcpTool($user, \Pterodactyl\Mcp\Tools\SetEggTool::class, [
            'server' => $server->uuid,
            'egg_id' => $server->egg_id,
            'nest_id' => $server->nest_id,
        ]);

        $response->assertHasErrors(['destructive']);
    }

    public function testReadScopeBlocksAdminTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $user->withAccessToken($this->keyFor($user, ['read']));

        $response = $this->callMcpTool($user, ListUsersTool::class);

        $response->assertHasErrors(['admin']);
    }

    public function testAdminScopeAllowsAdminTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $user->withAccessToken($this->keyFor($user, ['admin']));

        $response = $this->callMcpTool($user, ListUsersTool::class);

        $response->assertOk();
    }

    public function testNonRootUsersCannotCreateAdminScopedKeys(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => false]);

        $this->actingAs($user)
            ->postJson('/api/client/account/api-keys', [
                'description' => 'MCP admin key',
                'allowed_ips' => [],
                'mcp_scopes' => ['admin'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.meta.source_field', 'mcp_scopes')
            ->assertJsonPath('errors.0.detail', __('exceptions.mcp.admin_scope_root_only'));

        $this->assertSame(0, ApiKey::query()->where('user_id', $user->id)->count());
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

    public function testAccountApiKeyDefaultsToReadScope(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/client/account/api-keys', [
            'description' => 'Default MCP key',
            'allowed_ips' => [],
        ]);

        $response->assertOk()
            ->assertJsonPath('attributes.mcp_scopes', ['read']);

        /** @var ApiKey $key */
        $key = ApiKey::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame(['read'], $key->mcp_scopes);
    }

    public function testAccountApiKeyCanBeRestrictedToMcp(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/client/account/api-keys', [
            'description' => 'MCP only key',
            'allowed_ips' => [],
            'mcp_scopes' => ['read'],
            'mcp_only' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('attributes.mcp_only', true);

        /** @var ApiKey $key */
        $key = ApiKey::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertTrue($key->mcp_only);
    }

    public function testMcpOnlyKeyIsRejectedByTheClientApi(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $token = $user->createToken('mcp-only', [], ['read'], true);

        $this->withHeader('Authorization', 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken)
            ->getJson('/api/client/account')
            ->assertForbidden()
            ->assertJsonPath('errors.0.detail', __('exceptions.middleware.mcp_only_key_restricted'));
    }

    public function testMcpOnlyRootAdminKeyIsRejectedByTheApplicationApi(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $token = $user->createToken('mcp-only-admin', [], ['read'], true);

        $this->withHeaders([
            'Accept' => 'application/vnd.pterodactyl.v1+json',
            'Authorization' => 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken,
        ])->getJson('/api/application/users?per_page=1')
            ->assertForbidden()
            ->assertJsonPath('errors.0.detail', __('exceptions.middleware.mcp_only_key_restricted'));
    }

    public function testWriteScopeCannotScheduleDestructiveTaskActions(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = \Pterodactyl\Models\Schedule::factory()->create(['server_id' => $server->id]);
        $user->withAccessToken($this->keyFor($user, ['write']));

        $response = $this->callMcpTool($user, \Pterodactyl\Mcp\Tools\CreateScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'action' => 'command',
            'payload' => 'say hello',
            'time_offset' => 0,
        ]);

        $response->assertHasErrors(['destructive']);
        $this->assertSame(0, $schedule->tasks()->count());
    }

    public function testWriteScopeCannotSchedulePowerTaskActions(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = \Pterodactyl\Models\Schedule::factory()->create(['server_id' => $server->id]);
        $user->withAccessToken($this->keyFor($user, ['write']));

        $response = $this->callMcpTool($user, \Pterodactyl\Mcp\Tools\CreateScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'action' => 'power',
            'payload' => 'start',
            'time_offset' => 0,
        ]);

        $response->assertHasErrors(['destructive']);
        $this->assertSame(0, $schedule->tasks()->count());
    }

    public function testCredentialReturningToolsDisableIdempotencyCaching(): void
    {
        foreach ([
            \Pterodactyl\Mcp\Tools\CreateDatabaseTool::class,
            \Pterodactyl\Mcp\Tools\RotateDatabasePasswordTool::class,
        ] as $class) {
            $method = new \ReflectionMethod($class, 'cacheable');
            $method->setAccessible(true);

            $this->assertFalse($method->invoke($this->app->make($class)), $class);
        }
    }

    public function testMcpOnlyKeyCanUseMcpTools(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $token = $user->createToken('mcp-only', [], ['read'], true);

        $user->withAccessToken($token->accessToken);

        $response = $this->callMcpTool($user, ListServersTool::class);

        $response->assertOk();
    }

    public function testNormalAccountKeyCanUseTheClientApi(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $token = $user->createToken('normal', [], ['read'], false);

        $this->withHeader('Authorization', 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken)
            ->getJson('/api/client/account')
            ->assertOk();
    }
}
