<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\ListSubusersTool;
use Pterodactyl\Mcp\Tools\CreateSubuserTool;
use Pterodactyl\Mcp\Tools\DeleteSubuserTool;
use Pterodactyl\Mcp\Tools\UpdateSubuserTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

class SubuserToolsTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testSubusersCanBeListed(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        /** @var User $user */
        $user = User::factory()->create();
        Subuser::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'permissions' => [Permission::ACTION_FILE_READ],
        ]);

        $response = $this->callMcpTool($owner, ListSubusersTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $user) {
            $json->where('uuid', $server->uuid)
                ->has('subusers', 1, fn (AssertableJson $json) => $json
                    ->where('user_id', $user->id)
                    ->where('email', $user->email)
                    ->etc())
                ->etc();
        });
    }

    public function testSubuserCanBeCreated(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        /** @var User $user */
        $user = User::factory()->create(['email' => 'subuser@example.com']);

        $response = $this->callMcpTool($owner, CreateSubuserTool::class, [
            'server' => $server->uuid,
            'email' => $user->email,
            'permissions' => [Permission::ACTION_FILE_READ, 'not.a.permission'],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($user) {
            $json->where('subuser.user_id', $user->id)
                ->where('subuser.email', $user->email)
                ->etc();
        });

        $subuser = Subuser::query()->where('server_id', $server->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertContains(Permission::ACTION_FILE_READ, $subuser->permissions);
        $this->assertContains(Permission::ACTION_WEBSOCKET_CONNECT, $subuser->permissions);
        $this->assertNotContains('not.a.permission', $subuser->permissions);
    }

    public function testSubuserPermissionsCanBeUpdated(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        /** @var User $user */
        $user = User::factory()->create();
        $subuser = Subuser::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'permissions' => [Permission::ACTION_WEBSOCKET_CONNECT],
        ]);

        $repository = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $repository);

        $repository->shouldReceive('setServer')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)))
            ->andReturnSelf();
        $repository->shouldReceive('revokeUserJTI')->once()->with($user->id);

        $response = $this->callMcpTool($owner, UpdateSubuserTool::class, [
            'server' => $server->uuid,
            'subuser_id' => $subuser->id,
            'permissions' => [Permission::ACTION_FILE_READ, Permission::ACTION_CONTROL_CONSOLE],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($subuser) {
            $json->where('subuser.id', $subuser->id)
                ->etc();
        });

        $permissions = $subuser->refresh()->permissions;
        sort($permissions);

        $this->assertSame([
            Permission::ACTION_CONTROL_CONSOLE,
            Permission::ACTION_FILE_READ,
            Permission::ACTION_WEBSOCKET_CONNECT,
        ], $permissions);
    }

    public function testSubuserCanBeDeleted(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        /** @var User $user */
        $user = User::factory()->create();
        $subuser = Subuser::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
        ]);

        $repository = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $repository);

        $repository->shouldReceive('setServer')->once()->andReturnSelf();
        $repository->shouldReceive('revokeUserJTI')->once()->with($user->id);

        $response = $this->callMcpTool($owner, DeleteSubuserTool::class, [
            'server' => $server->uuid,
            'subuser_id' => $subuser->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($subuser) {
            $json->where('subuser_id', $subuser->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('subusers', ['id' => $subuser->id]);
    }

    public function testSubuserWithoutPermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, ListSubusersTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['user.read']);
    }

    public function testSubuserCannotGrantPermissionsTheyDoNotHave(): void
    {
        [, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);
        $actor = User::factory()->create();
        Subuser::factory()->create([
            'server_id' => $server->id,
            'user_id' => $actor->id,
            'permissions' => [Permission::ACTION_USER_CREATE, Permission::ACTION_FILE_READ, Permission::ACTION_WEBSOCKET_CONNECT],
        ]);
        $target = User::factory()->create();

        $response = $this->callMcpTool($actor, CreateSubuserTool::class, [
            'server' => $server->uuid,
            'email' => $target->email,
            'permissions' => [Permission::ACTION_CONTROL_CONSOLE],
        ]);

        $response->assertHasErrors(['Cannot assign permissions']);
        $this->assertDatabaseMissing('subusers', ['server_id' => $server->id, 'user_id' => $target->id]);
    }

    public function testSubuserCannotUpdateTheirOwnPermissions(): void
    {
        [, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);
        $actor = User::factory()->create();
        $subuser = Subuser::factory()->create([
            'server_id' => $server->id,
            'user_id' => $actor->id,
            'permissions' => [Permission::ACTION_USER_UPDATE, Permission::ACTION_FILE_READ, Permission::ACTION_WEBSOCKET_CONNECT],
        ]);

        $response = $this->callMcpTool($actor, UpdateSubuserTool::class, [
            'server' => $server->uuid,
            'subuser_id' => $subuser->id,
            'permissions' => [Permission::ACTION_FILE_READ],
        ]);

        $response->assertHasErrors(['Editing your own']);
    }

    public function testUpdateSubuserRequiresPermissions(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);
        $user = User::factory()->create();
        $subuser = Subuser::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        $response = $this->callMcpTool($owner, UpdateSubuserTool::class, [
            'server' => $server->uuid,
            'subuser_id' => $subuser->id,
        ]);

        $response->assertHasErrors(['permissions']);
    }
}
