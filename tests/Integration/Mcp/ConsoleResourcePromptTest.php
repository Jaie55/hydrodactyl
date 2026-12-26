<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Mcp\Tools\GetServerTpsTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Resources\ServerResource;
use Pterodactyl\Mcp\Prompts\AuditServerPrompt;
use Pterodactyl\Mcp\Resources\ServersResource;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Prompts\TuneSchedulePrompt;
use Pterodactyl\Mcp\Tools\GetServerConsoleTool;
use Pterodactyl\Mcp\Prompts\RestoreBackupPrompt;
use Pterodactyl\Mcp\Prompts\InspectDatabasePrompt;
use Pterodactyl\Mcp\Prompts\EditScheduleTaskPrompt;
use Pterodactyl\Mcp\Prompts\ManageAllocationPrompt;
use Pterodactyl\Mcp\Prompts\TroubleshootServerPrompt;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

class ConsoleResourcePromptTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testConsoleEndpointCanBeGenerated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, GetServerConsoleTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->has('socket')
                ->has('token')
                ->has('expires_at')
                ->etc();
        });

        $response->assertSee('/api/servers/' . $server->uuid . '/ws');
    }

    public function testConsoleEndpointRequiresWebsocketPermission(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, GetServerConsoleTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['websocket.connect']);
    }

    public function testConsoleTokenIsViewOnly(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, GetServerConsoleTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk();

        $ref = new \ReflectionProperty($response, 'response');
        $ref->setAccessible(true);
        $data = $ref->getValue($response)->toArray();
        $token = $data['result']['structuredContent']['token'] ?? null;

        if (!is_string($token)) {
            $text = $data['result']['content'][0]['text'] ?? '';
            preg_match('/eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+/', $text, $matches);
            $token = $matches[0] ?? '';
        }

        $payload = json_decode(base64_decode(strtr(explode('.', $token)[1] ?? '', '-_', '+/')), true);
        $this->assertSame([Permission::ACTION_WEBSOCKET_CONNECT], $payload['permissions'] ?? null);
    }

    public function testResourcesAndPromptsRequireReadScope(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        /** @var ApiKey $key */
        $key = ApiKey::factory()->create([
            'user_id' => $user->id,
            'key_type' => ApiKey::TYPE_ACCOUNT,
            'mcp_scopes' => [],
        ]);
        $user->withAccessToken($key);

        HydrodactylServer::actingAs($user)
            ->resource(ServersResource::class)
            ->assertHasErrors(['read']);

        HydrodactylServer::actingAs($user)
            ->prompt(TroubleshootServerPrompt::class, [
                'server' => $server->uuid,
                'issue' => 'Broken',
            ])
            ->assertHasErrors(['read']);
    }

    public function testCompletionsRespectServerPermissions(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);
        $this->attachDefaultKey($user);

        /** @var Backup $backup */
        $backup = Backup::factory()->create(['server_id' => $server->id]);
        /** @var Schedule $schedule */
        $schedule = Schedule::factory()->create(['server_id' => $server->id]);
        $allocation = $server->allocations()->firstOrFail();

        HydrodactylServer::actingAs($user)
            ->completion(RestoreBackupPrompt::class, 'backup', '', ['server' => $server->uuid])
            ->assertHasCompletions([]);

        HydrodactylServer::actingAs($user)
            ->completion(TuneSchedulePrompt::class, 'schedule', '', ['server' => $server->uuid])
            ->assertHasCompletions([]);

        HydrodactylServer::actingAs($user)
            ->completion(ManageAllocationPrompt::class, 'allocation', '', ['server' => $server->uuid])
            ->assertHasCompletions([]);
    }

    public function testTpsCanBeReadFromTheNewestLog(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = \Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getDirectory')->once()->with('/logs')->andReturn([
            ['name' => 'latest.log', 'file' => true, 'modified' => '2026-12-03T10:00:00+00:00'],
        ]);
        $repository->shouldReceive('getContent')->once()->with('/logs/latest.log', \Mockery::type('int'))->andReturn(implode("\n", [
            '[10:00:00] [Server thread/INFO]: Starting server',
            '[10:00:05] [Server thread/INFO]: TPS from last 1m, 5m, 15m: 19.98, 19.95, 19.90',
        ]));

        $response = $this->callMcpTool($user, GetServerTpsTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('path', '/logs/latest.log')
                ->where('tps.1m', 19.98)
                ->where('tps.5m', 19.95)
                ->where('tps.15m', 19.90)
                ->etc();
        });
    }

    public function testServersResourceListsAccessibleServers(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->resource(ServersResource::class);

        $response->assertOk()->assertName('servers')->assertSee($server->uuid)->assertSee($server->name);
    }

    public function testServerResourceReturnsASingleServer(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->resource(ServerResource::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertName('server')->assertSee($server->uuid)->assertSee($server->egg->name);
    }

    public function testTroubleshootPromptIncludesServerContext(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->prompt(TroubleshootServerPrompt::class, [
            'server' => $server->uuid,
            'issue' => 'The server keeps restarting.',
        ]);

        $response->assertOk()
            ->assertName('troubleshoot-server')
            ->assertSee($server->name)
            ->assertSee('The server keeps restarting.')
            ->assertSee('get-server-logs');
    }

    public function testAuditPromptIncludesReadOnlyInstructions(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->prompt(AuditServerPrompt::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()
            ->assertName('audit-server')
            ->assertSee($server->name)
            ->assertSee('list-backups')
            ->assertSee('Never change configuration during an audit.');
    }

    public function testServerResourceReturnsInvalidParamsForMissingServer(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);

        HydrodactylServer::actingAs($user)
            ->resource(ServerResource::class, ['server' => '00000000-0000-0000-0000-000000000000'])
            ->assertHasErrors(['Server not found']);
    }

    public function testServerArgumentsCanBeCompleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        HydrodactylServer::actingAs($user)
            ->completion(TroubleshootServerPrompt::class, 'server', '')
            ->assertHasCompletions([$server->uuid]);

        HydrodactylServer::actingAs($user)
            ->completion(AuditServerPrompt::class, 'server', '')
            ->assertHasCompletions([$server->uuid]);

        HydrodactylServer::actingAs($user)
            ->completion(ServerResource::class, 'server', '')
            ->assertHasCompletions([$server->uuid]);
    }

    public function testServerEntityArgumentsCanBeCompleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);
        $server = $this->createServerModel(['owner_id' => $user->id]);

        /** @var Backup $backup */
        $backup = Backup::factory()->create(['server_id' => $server->id]);
        /** @var Schedule $schedule */
        $schedule = Schedule::factory()->create(['server_id' => $server->id]);
        /** @var Task $task */
        $task = Task::factory()->create(['schedule_id' => $schedule->id]);
        /** @var Database $database */
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'database_host_id' => DatabaseHost::factory()->create()->id,
        ]);
        $allocation = $server->allocations()->firstOrFail();

        HydrodactylServer::actingAs($user)
            ->completion(RestoreBackupPrompt::class, 'backup', '', ['server' => $server->uuid])
            ->assertHasCompletions([$backup->uuid]);

        HydrodactylServer::actingAs($user)
            ->completion(TuneSchedulePrompt::class, 'schedule', '', ['server' => $server->uuid])
            ->assertHasCompletions([(string) $schedule->id]);

        HydrodactylServer::actingAs($user)
            ->completion(EditScheduleTaskPrompt::class, 'task', '', [
                'server' => $server->uuid,
                'schedule' => (string) $schedule->id,
            ])
            ->assertHasCompletions([(string) $task->id]);

        HydrodactylServer::actingAs($user)
            ->completion(InspectDatabasePrompt::class, 'database', '', ['server' => $server->uuid])
            ->assertHasCompletions([(string) $database->id]);

        HydrodactylServer::actingAs($user)
            ->completion(ManageAllocationPrompt::class, 'allocation', '', ['server' => $server->uuid])
            ->assertHasCompletions([(string) $allocation->id]);
    }

    public function testPromptArgumentsAreValidated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->attachDefaultKey($user);

        HydrodactylServer::actingAs($user)
            ->prompt(TroubleshootServerPrompt::class, ['issue' => 'Broken'])
            ->assertHasErrors(['server']);

        HydrodactylServer::actingAs($user)
            ->prompt(AuditServerPrompt::class, ['server' => 'not-a-server'])
            ->assertHasErrors(['Server not found']);
    }
}
