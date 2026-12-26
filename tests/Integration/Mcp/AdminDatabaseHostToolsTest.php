<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\DatabaseHost;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\GetDatabaseHostTool;
use Pterodactyl\Mcp\Tools\ListDatabaseHostsTool;
use Pterodactyl\Mcp\Tools\CreateDatabaseHostTool;
use Pterodactyl\Mcp\Tools\DeleteDatabaseHostTool;
use Pterodactyl\Mcp\Tools\UpdateDatabaseHostTool;
use Pterodactyl\Services\Databases\Hosts\HostUpdateService;
use Pterodactyl\Services\Databases\Hosts\HostCreationService;

class AdminDatabaseHostToolsTest extends McpTestCase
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

    public function testDatabaseHostsCanBeListedAndRead(): void
    {
        $admin = $this->admin();
        $host = DatabaseHost::factory()->create(['name' => 'MCP Host']);

        $listed = $this->callMcpTool($admin, ListDatabaseHostsTool::class);

        $listed->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($host) {
            $json->has('database_hosts', 1, fn (AssertableJson $json) => $json
                ->where('id', $host->id)
                ->where('name', 'MCP Host')
                ->etc())
                ->etc();
        });

        $read = $this->callMcpTool($admin, GetDatabaseHostTool::class, [
            'database_host' => $host->id,
        ]);

        $read->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($host) {
            $json->where('database_host.id', $host->id)
                ->where('database_host.username', $host->username)
                ->etc();
        });
    }

    public function testDatabaseHostCanBeCreated(): void
    {
        $admin = $this->admin();
        $host = DatabaseHost::factory()->create(['name' => 'Created Host']);

        $service = \Mockery::mock(HostCreationService::class);
        $this->app->instance(HostCreationService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(function (array $data) {
                return $data['name'] === 'Created Host'
                    && $data['host'] === 'mysql.example.com'
                    && $data['port'] === 3306;
            }))
            ->andReturn($host);

        $response = $this->callMcpTool($admin, CreateDatabaseHostTool::class, [
            'name' => 'Created Host',
            'host' => 'mysql.example.com',
            'username' => 'pterodactyl',
            'password' => 'secret',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($host) {
            $json->where('database_host.id', $host->id)
                ->etc();
        });
    }

    public function testDatabaseHostCanBeUpdated(): void
    {
        $admin = $this->admin();
        $host = DatabaseHost::factory()->create(['name' => 'Old Host']);

        $service = \Mockery::mock(HostUpdateService::class);
        $this->app->instance(HostUpdateService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with($host->id, \Mockery::on(function (array $data) {
                return $data['name'] === 'New Host' && !array_key_exists('password', $data);
            }))
            ->andReturnUsing(function () use ($host) {
                $host->update(['name' => 'New Host']);

                return $host;
            });

        $response = $this->callMcpTool($admin, UpdateDatabaseHostTool::class, [
            'database_host' => $host->id,
            'name' => 'New Host',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($host) {
            $json->where('database_host.id', $host->id)
                ->where('database_host.name', 'New Host')
                ->etc();
        });
    }

    public function testDatabaseHostCanBeDeleted(): void
    {
        $admin = $this->admin();
        $host = DatabaseHost::factory()->create();

        $response = $this->callMcpTool($admin, DeleteDatabaseHostTool::class, [
            'database_host' => $host->id,
        ]);

        $response->assertOk();
        $this->assertDatabaseMissing('database_hosts', ['id' => $host->id]);
    }

    public function testUnexpectedDatabaseHostErrorsDoNotLeakInternals(): void
    {
        $admin = $this->admin();

        $service = \Mockery::mock(HostCreationService::class);
        $this->app->instance(HostCreationService::class, $service);
        $service->shouldReceive('handle')->once()->andThrow(new \RuntimeException('SQLSTATE secret internal details'));

        $response = $this->callMcpTool($admin, CreateDatabaseHostTool::class, [
            'name' => 'Broken Host',
            'host' => 'mysql.example.com',
            'username' => 'pterodactyl',
            'password' => 'secret',
        ]);

        $response->assertHasErrors(['could not be completed']);
        $response->assertDontSee('SQLSTATE secret internal details');
    }
}
