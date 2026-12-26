<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Setting;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Mcp\Tools\GetSettingsTool;
use Pterodactyl\Mcp\Tools\CreateServerTool;
use Pterodactyl\Mcp\Tools\DeleteServerTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\UpdateSettingsTool;
use Pterodactyl\Mcp\Tools\ListAdminServersTool;
use Pterodactyl\Services\Servers\ServerCreationService;
use Pterodactyl\Services\Servers\ServerDeletionService;

class AdminServerSettingsToolsTest extends McpTestCase
{
    private const SETTINGS_KEYS = [
        'settings::app:name',
        'settings::pterodactyl:mcp:enabled',
        'settings::pterodactyl:captcha:provider',
        'settings::pterodactyl:captcha:turnstile:site_key',
        'settings::pterodactyl:captcha:turnstile:secret_key',
        'settings::pterodactyl:captcha:hcaptcha:site_key',
        'settings::pterodactyl:captcha:hcaptcha:secret_key',
        'settings::pterodactyl:captcha:recaptcha:site_key',
        'settings::pterodactyl:captcha:recaptcha:secret_key',
        'settings::pterodactyl:captcha:cap:site_key',
        'settings::pterodactyl:captcha:cap:secret_key',
        'settings::pterodactyl:captcha:cap:server_url',
        'settings::passkeys:enabled',
        'settings::passkeys:max_per_user',
        'settings::passkeys:relying_party_id',
        'settings::passkeys:allowed_origins',
    ];

    protected function tearDown(): void
    {
        Setting::query()->whereIn('key', self::SETTINGS_KEYS)->delete();
        Cache::forget('pterodactyl:settings:all');
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['root_admin' => true]);
    }

    private function egg(Nest $nest): Egg
    {
        /** @var Egg $egg */
        $egg = Egg::factory()->create([
            'nest_id' => $nest->id,
            'author' => 'author@example.com',
            'docker_images' => ['java' => 'ghcr.io/pterodactyl/yolks:java_21'],
            'config_stop' => 'stop',
            'config_startup' => '{}',
            'config_logs' => '{}',
            'config_files' => '{}',
        ]);

        return $egg;
    }

    public function testEveryServerCanBeListed(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel(['name' => 'MCP Admin Server']);

        $response = $this->callMcpTool($admin, ListAdminServersTool::class, [
            'search' => 'MCP Admin Server',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('total', 1)
                ->has('servers', 1, fn (AssertableJson $json) => $json
                    ->where('uuid', $server->uuid)
                    ->where('name', 'MCP Admin Server')
                    ->etc())
                ->etc();
        });
    }

    public function testServerCanBeCreated(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $location = Location::factory()->create();
        $node = Node::factory()->create(['location_id' => $location->id]);
        $nest = Nest::factory()->create();
        $egg = $this->egg($nest);
        $allocation = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => null]);
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        $service = \Mockery::mock(ServerCreationService::class);
        $this->app->instance(ServerCreationService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(function (array $data) use ($owner, $node, $egg, $allocation) {
                return $data['name'] === 'Created By MCP'
                    && $data['owner_id'] === $owner->id
                    && $data['node_id'] === $node->id
                    && $data['egg_id'] === $egg->id
                    && $data['allocation_id'] === $allocation->id
                    && $data['environment'] === ['SERVER_JARFILE' => 'server.jar'];
            }))
            ->andReturn($server);

        $response = $this->callMcpTool($admin, CreateServerTool::class, [
            'name' => 'Created By MCP',
            'owner_id' => $owner->id,
            'node_id' => $node->id,
            'allocation_id' => $allocation->id,
            'egg_id' => $egg->id,
            'memory' => 1024,
            'disk' => 2048,
            'environment' => ['SERVER_JARFILE' => 'server.jar'],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('server.uuid', $server->uuid)
                ->etc();
        });
    }

    public function testServerCanBeDeleted(): void
    {
        $admin = $this->admin();
        $server = $this->createServerModel();

        $service = \Mockery::mock(ServerDeletionService::class);
        $this->app->instance(ServerDeletionService::class, $service);
        $service->shouldReceive('withForce')->once()->with(true)->andReturnSelf();
        $service->shouldReceive('handle')->once()->with(\Mockery::on(fn ($value) => $value->is($server)));

        $response = $this->callMcpTool($admin, DeleteServerTool::class, [
            'server' => $server->uuid,
            'force' => true,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('server_uuid', $server->uuid)
                ->where('status', 'deleted')
                ->etc();
        });
    }

    public function testSettingsCanBeRead(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, GetSettingsTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->has('general')
                ->has('advanced')
                ->has('mcp')
                ->has('mail')
                ->has('captcha')
                ->has('passkeys')
                ->where('mcp.pterodactyl:mcp:enabled', false)
                ->missing('mail.mail:mailers:smtp:password')
                ->etc();
        });
    }

    public function testSettingsOutputSchemaIncludesPasskeys(): void
    {
        /** @var GetSettingsTool $tool */
        $tool = $this->app->make(GetSettingsTool::class);

        /** @var array<string, mixed> $outputSchema */
        $outputSchema = $tool->toArray()['outputSchema'] ?? [];
        /** @var array<string, mixed> $properties */
        $properties = $outputSchema['properties'] ?? [];

        $this->assertArrayHasKey('passkeys', $properties);
    }

    public function testGeneralSettingsCanBeUpdated(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateSettingsTool::class, [
            'group' => 'general',
            'values' => [
                ['key' => 'app:name', 'value' => 'Hydrodactyl Test'],
            ],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('group', 'general')
                ->where('updated', ['app:name'])
                ->where('status', 'ok')
                ->etc();
        });

        $this->assertDatabaseHas('settings', [
            'key' => 'settings::app:name',
            'value' => 'Hydrodactyl Test',
        ]);
    }

    public function testBooleanSettingsCanBeUpdated(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateSettingsTool::class, [
            'group' => 'mcp',
            'values' => [
                ['key' => 'pterodactyl:mcp:enabled', 'value' => 'true'],
            ],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('settings', [
            'key' => 'settings::pterodactyl:mcp:enabled',
            'value' => 'true',
        ]);
    }

    public function testPasskeySettingsCanBeUpdated(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateSettingsTool::class, [
            'group' => 'passkeys',
            'values' => [
                ['key' => 'passkeys:enabled', 'value' => true],
                ['key' => 'passkeys:max_per_user', 'value' => 5],
                ['key' => 'passkeys:relying_party_id', 'value' => 'panel.example.com'],
                ['key' => 'passkeys:allowed_origins', 'value' => 'https://panel.example.com'],
            ],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('group', 'passkeys')
                ->where('status', 'ok')
                ->etc();
        });

        $this->assertDatabaseHas('settings', ['key' => 'settings::passkeys:enabled', 'value' => 'true']);
        $this->assertDatabaseHas('settings', ['key' => 'settings::passkeys:max_per_user', 'value' => '5']);
        $this->assertDatabaseHas('settings', ['key' => 'settings::passkeys:relying_party_id', 'value' => 'panel.example.com']);
        $this->assertDatabaseHas('settings', ['key' => 'settings::passkeys:allowed_origins', 'value' => 'https://panel.example.com']);
    }

    public function testRegularUserCannotChangeSettings(): void
    {
        $user = User::factory()->create();

        $response = $this->callMcpTool($user, UpdateSettingsTool::class, [
            'group' => 'general',
            'values' => [
                ['key' => 'app:name', 'value' => 'Nope'],
            ],
        ]);

        $response->assertHasErrors(['root administrator']);
    }

    public function testPasskeySettingsAreNormalizedLikeThePanel(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateSettingsTool::class, [
            'group' => 'passkeys',
            'values' => [
                ['key' => 'passkeys:enabled', 'value' => true],
                ['key' => 'passkeys:max_per_user', 'value' => '5'],
                ['key' => 'passkeys:relying_party_id', 'value' => 'Panel.Example.COM'],
                ['key' => 'passkeys:allowed_origins', 'value' => 'HTTPS://Panel.Example.COM/'],
            ],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('settings', [
            'key' => 'settings::passkeys:relying_party_id',
            'value' => 'panel.example.com',
        ]);
        $this->assertDatabaseHas('settings', [
            'key' => 'settings::passkeys:allowed_origins',
            'value' => 'https://panel.example.com',
        ]);
    }

    public function testChangingCaptchaProviderClearsPreviousCredentials(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateSettingsTool::class, [
            'group' => 'captcha',
            'values' => [
                ['key' => 'pterodactyl:captcha:provider', 'value' => 'none'],
                ['key' => 'pterodactyl:captcha:turnstile:site_key', 'value' => 'old-site-key'],
                ['key' => 'pterodactyl:captcha:turnstile:secret_key', 'value' => 'old-secret-key'],
            ],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('settings', [
            'key' => 'settings::pterodactyl:captcha:turnstile:site_key',
            'value' => '',
        ]);
        $this->assertDatabaseHas('settings', [
            'key' => 'settings::pterodactyl:captcha:turnstile:secret_key',
            'value' => '',
        ]);
    }
}
