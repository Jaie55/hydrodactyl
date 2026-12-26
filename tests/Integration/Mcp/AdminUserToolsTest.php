<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Mcp\Tools\GetUserTool;
use Pterodactyl\Mcp\Tools\ListUsersTool;
use Pterodactyl\Mcp\Tools\CreateUserTool;
use Pterodactyl\Mcp\Tools\UpdateUserTool;
use Pterodactyl\Mcp\Tools\DeleteUserTool;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Notifications\AccountCreated;

class AdminUserToolsTest extends McpTestCase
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

    public function testUsersCanBeListed(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['username' => 'target-user']);

        $response = $this->callMcpTool($admin, ListUsersTool::class, [
            'search' => 'target-user',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($other) {
            $json->where('total', 1)
                ->has('users', 1, fn (AssertableJson $json) => $json
                    ->where('id', $other->id)
                    ->where('username', 'target-user')
                    ->etc())
                ->etc();
        });
    }

    public function testUserDeletionCanBePreviewed(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->callMcpTool($admin, DeleteUserTool::class, [
            'user' => $target->id,
            'dry_run' => true,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($target) {
            $json->where('dry_run', true)
                ->where('user_id', $target->id)
                ->where('status', 'would_delete')
                ->etc();
        });

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function testCreateUserIsIdempotentWithTheSameKey(): void
    {
        Notification::fake();
        Cache::flush();

        $admin = $this->admin();

        $arguments = [
            'email' => 'idempotent-user@example.com',
            'username' => 'idempotent-user',
            'name_first' => 'Idempotent',
            'name_last' => 'User',
            'password' => 'SuperSecret123',
            'idempotency_key' => 'create-user-once',
        ];

        $this->callMcpTool($admin, CreateUserTool::class, $arguments)->assertOk();
        $this->callMcpTool($admin, CreateUserTool::class, $arguments)->assertOk();

        $this->assertSame(
            1,
            User::query()->where('email', 'idempotent-user@example.com')->count(),
        );

        Cache::flush();
    }

    public function testUserCanBeReadByEmail(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $response = $this->callMcpTool($admin, GetUserTool::class, [
            'user' => $user->email,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($user) {
            $json->where('user.id', $user->id)
                ->where('user.email', $user->email)
                ->etc();
        });
    }

    public function testUserCanBeCreated(): void
    {
        Notification::fake();

        $admin = $this->admin();

        $response = $this->callMcpTool($admin, CreateUserTool::class, [
            'email' => 'new-user@example.com',
            'username' => 'new-user',
            'name_first' => 'New',
            'name_last' => 'User',
            'password' => 'SuperSecret123',
            'root_admin' => false,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('user.username', 'new-user')
                ->where('user.root_admin', false)
                ->etc();
        });

        $this->assertDatabaseHas('users', [
            'username' => 'new-user',
            'email' => 'new-user@example.com',
            'root_admin' => false,
        ]);

        Notification::assertSentTo(User::query()->where('username', 'new-user')->firstOrFail(), AccountCreated::class);
    }

    public function testUserCanBeUpdated(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['name_first' => 'Old']);

        $response = $this->callMcpTool($admin, UpdateUserTool::class, [
            'user' => $user->id,
            'name_first' => 'Updated',
            'root_admin' => true,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($user) {
            $json->where('user.id', $user->id)
                ->where('user.name_first', 'Updated')
                ->where('user.root_admin', true)
                ->etc();
        });

        $this->assertSame('Updated', $user->refresh()->name_first);
        $this->assertTrue($user->root_admin);
    }

    public function testUserCanBeDeleted(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $response = $this->callMcpTool($admin, DeleteUserTool::class, [
            'user' => $user->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($user) {
            $json->where('user_id', $user->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function testAdministratorCannotDeleteTheirOwnAccount(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, DeleteUserTool::class, [
            'user' => $admin->id,
        ]);

        $response->assertHasErrors(['own account']);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function testRegularUserCannotUseAdminTools(): void
    {
        $user = User::factory()->create();

        $response = $this->callMcpTool($user, ListUsersTool::class);

        $response->assertHasErrors(['root administrator']);
    }

    public function testLastRootAdministratorCannotBeDemoted(): void
    {
        $admin = $this->admin();
        User::query()->where('id', '!=', $admin->id)->update(['root_admin' => false]);

        $response = $this->callMcpTool($admin, UpdateUserTool::class, [
            'user' => $admin->id,
            'root_admin' => false,
        ]);

        $response->assertHasErrors(['last root administrator']);
        $this->assertTrue($admin->refresh()->root_admin);
    }
}
