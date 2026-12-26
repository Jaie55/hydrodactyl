<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Mcp\Tools\ListDatabasesTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\CreateDatabaseTool;
use Pterodactyl\Mcp\Tools\DeleteDatabaseTool;
use Pterodactyl\Mcp\Tools\GetDatabaseCredentialsTool;
use Pterodactyl\Mcp\Tools\RotateDatabasePasswordTool;
use Pterodactyl\Services\Databases\DatabasePasswordService;
use Pterodactyl\Services\Databases\DatabaseManagementService;
use Pterodactyl\Services\Databases\DeployServerDatabaseService;

class DatabaseToolsTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function databaseFor(int $serverId): Database
    {
        /** @var DatabaseHost $host */
        $host = DatabaseHost::factory()->create();

        /** @var Database $database */
        $database = Database::factory()->create([
            'server_id' => $serverId,
            'database_host_id' => $host->id,
        ]);

        return $database;
    }

    public function testDatabasesCanBeListed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $this->databaseFor($server->id);

        $response = $this->callMcpTool($user, ListDatabasesTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->has('databases', 1, fn (AssertableJson $json) => $json->has('name')->etc())
                ->etc();
        });

        $response->assertDontSee('test123');
    }

    public function testDatabaseCanBeCreated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $database = $this->databaseFor($server->id);

        $service = \Mockery::mock(DeployServerDatabaseService::class);
        $this->app->instance(DeployServerDatabaseService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($server)), ['database' => 'backup', 'remote' => '%'])
            ->andReturn($database);

        $response = $this->callMcpTool($user, CreateDatabaseTool::class, [
            'server' => $server->uuid,
            'database' => 'backup',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($database) {
            $json->where('database.id', $database->id)
                ->where('database.password', 'test123')
                ->etc();
        });
    }

    public function testInvalidRemoteIsRejected(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, CreateDatabaseTool::class, [
            'server' => $server->uuid,
            'database' => 'backup',
            'remote' => 'bad host value',
        ]);

        $response->assertHasErrors(['format is invalid']);
    }

    public function testDatabasePasswordCanBeRotated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $database = $this->databaseFor($server->id);

        $service = \Mockery::mock(DatabasePasswordService::class);
        $this->app->instance(DatabasePasswordService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($database)));

        $response = $this->callMcpTool($user, RotateDatabasePasswordTool::class, [
            'server' => $server->uuid,
            'database_id' => $database->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($database) {
            $json->where('database.id', $database->id)
                ->where('database.password', 'test123')
                ->etc();
        });
    }

    public function testDatabaseCanBeDeleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $database = $this->databaseFor($server->id);

        $service = \Mockery::mock(DatabaseManagementService::class);
        $this->app->instance(DatabaseManagementService::class, $service);
        $service->shouldReceive('delete')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($database)));

        $response = $this->callMcpTool($user, DeleteDatabaseTool::class, [
            'server' => $server->uuid,
            'database_id' => $database->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($database) {
            $json->where('database_id', $database->id)
                ->where('status', 'deleted')
                ->etc();
        });
    }

    public function testDatabaseCredentialsCanBeRead(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $database = $this->databaseFor($server->id);

        $response = $this->callMcpTool($user, GetDatabaseCredentialsTool::class, [
            'server' => $server->uuid,
            'database_id' => $database->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($database) {
            $json->where('database.id', $database->id)
                ->where('database.password', 'test123')
                ->etc();
        });
    }

    public function testSubuserWithoutDatabasePermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, ListDatabasesTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['database.read']);
    }
}
