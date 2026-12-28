<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;

class McpEndpointTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function initializePayload(): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => [],
                'clientInfo' => ['name' => 'phpunit', 'version' => '1.0.0'],
            ],
        ];
    }

    public function testEndpointIsHiddenWhenDisabled(): void
    {
        config()->set('pterodactyl.mcp.enabled', false);

        $this->postJson('/mcp', $this->initializePayload())->assertNotFound();
        $this->getJson('/mcp')->assertNotFound();
        $this->deleteJson('/mcp')->assertNotFound();
    }

    public function testEndpointRequiresAuthentication(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        $this->postJson('/mcp', $this->initializePayload())->assertUnauthorized();
    }

    public function testApplicationApiKeysAreRejected(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        /** @var ApiKey $key */
        $key = ApiKey::factory()->for($user)->create(['key_type' => ApiKey::TYPE_APPLICATION]);

        $this->withHeader('Authorization', 'Bearer ' . $key->identifier . decrypt($key->token))
            ->postJson('/mcp', $this->initializePayload())
            ->assertForbidden();
    }

    public function testApplicationApiKeyErrorUsesTheAccountLanguage(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create(['language' => 'es-ES']);
        /** @var ApiKey $key */
        $key = ApiKey::factory()->for($user)->create(['key_type' => ApiKey::TYPE_APPLICATION]);

        $this->withHeader('Authorization', 'Bearer ' . $key->identifier . decrypt($key->token))
            ->postJson('/mcp', $this->initializePayload())
            ->assertForbidden()
            ->assertJsonPath('errors.0.detail', 'El endpoint MCP requiere una clave de API personal de la cuenta enviada como Bearer token.');
    }

    private function tokenHeaders(User $user): array
    {
        $token = $user->createToken('mcp', []);

        return ['Authorization' => 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken];
    }

    private function modernRequest(string $method, array $params = [], array $headers = []): \Illuminate\Testing\TestResponse
    {
        $params['_meta'] = [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
            'io.modelcontextprotocol/clientInfo' => ['name' => 'phpunit', 'version' => '1.0.0'],
        ];

        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => random_int(1, 100000),
            'method' => $method,
            'params' => $params,
        ], array_merge([
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => $method,
        ], $headers));
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<int, string>
     */
    private function searchToolNames(array $headers, string $query): array
    {
        $response = $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'search_tools',
                'arguments' => ['query' => $query, 'limit' => 10],
            ], ['Mcp-Name' => 'search_tools'])
            ->assertOk();

        $text = $response->json('result.content.0.text');
        $decoded = json_decode((string) $text, true);

        $this->assertIsArray($decoded, (string) $text);

        return array_column($decoded['tools'], 'name');
    }

    public function testServerDiscoverAdvertisesSupportedProtocol(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();

        $response = $this->withHeaders($this->tokenHeaders($user))
            ->modernRequest('server/discover')
            ->assertOk();

        $response->assertJsonPath('result.supportedVersions.0', '2026-07-28')
            ->assertJsonPath('result.resultType', 'complete')
            ->assertJsonPath('result.ttlMs', 300000)
            ->assertJsonPath('result.cacheScope', 'private');

        /** @var array<string, mixed> $meta */
        $meta = $response->json('result._meta');
        $this->assertSame('Hydrodactyl', $meta['io.modelcontextprotocol/serverInfo']['name'] ?? null);

        /** @var array<string, mixed> $capabilities */
        $capabilities = $response->json('result.capabilities');
        $this->assertArrayHasKey('completions', $capabilities);
    }

    public function testModernToolsListIncludesCacheHints(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();

        $response = $this->withHeaders($this->tokenHeaders($user))
            ->modernRequest('tools/list')
            ->assertOk();

        $response->assertJsonPath('result.resultType', 'complete')
            ->assertJsonPath('result.cacheScope', 'private');

        /** @var array<int, array<string, mixed>> $tools */
        $tools = $response->json('result.tools');
        $this->assertIsArray($tools, (string) $response->getContent());
        $this->assertSame(['search_tools', 'execute_tools'], array_column($tools, 'name'));
    }

    public function testModernToolCallRequiresMatchingNameHeader(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $headers = $this->tokenHeaders($user);

        $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'search_tools',
                'arguments' => ['query' => 'list-servers'],
            ], ['Mcp-Name' => 'wrong-tool'])
            ->assertStatus(400)
            ->assertJsonPath('error.code', -32020);

        $response = $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'search_tools',
                'arguments' => ['query' => 'list-servers'],
            ], ['Mcp-Name' => 'search_tools'])
            ->assertOk();

        $response->assertJsonPath('result.resultType', 'complete');
    }

    public function testModernResourcesAndPromptsAreListed(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $headers = $this->tokenHeaders($user);

        $resources = $this->withHeaders($headers)
            ->modernRequest('resources/list')
            ->assertOk();

        $resources->assertJsonPath('result.resultType', 'complete')
            ->assertJsonPath('result.resources.0.name', 'servers');

        $prompts = $this->withHeaders($headers)
            ->modernRequest('prompts/list')
            ->assertOk();

        $prompts->assertJsonPath('result.resultType', 'complete')
            ->assertJsonPath('result.prompts.0.name', 'troubleshoot-server');
    }

    public function testModernToolSearchHidesToolsOutsideMcpScopes(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $readToken = $user->createToken('mcp-read', [], ['read']);
        $headers = ['Authorization' => 'Bearer ' . $readToken->accessToken->identifier . $readToken->plainTextToken];

        $this->assertContains('list-servers', $this->searchToolNames($headers, 'list-servers'));
        $this->assertNotContains('send-power-action', $this->searchToolNames($headers, 'send-power-action'));
        $this->assertNotContains('list-users', $this->searchToolNames($headers, 'list-users'));
    }

    public function testModernToolSearchShowsAdminToolsForAdminScope(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $admin */
        $admin = User::factory()->create(['root_admin' => true]);
        $adminToken = $admin->createToken('mcp-admin', [], ['admin']);
        $headers = ['Authorization' => 'Bearer ' . $adminToken->accessToken->identifier . $adminToken->plainTextToken];

        $this->assertContains('send-power-action', $this->searchToolNames($headers, 'send-power-action'));
        $this->assertContains('list-users', $this->searchToolNames($headers, 'list-users'));
    }

    public function testMcpOnlyKeyCanUseTheEndpoint(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $token = $user->createToken('mcp-only', [], ['read'], true);
        $headers = ['Authorization' => 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken];

        $response = $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'search_tools',
                'arguments' => ['query' => 'get-account', 'limit' => 5],
            ], ['Mcp-Name' => 'search_tools'])
            ->assertOk();

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertContains('get-account', array_column($payload['tools'], 'name'));
    }

    public function testToolsCalledThroughTheEndpointAreMarkedAsMcpActivity(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $token = $user->createToken('mcp-write', [], ['write'], true);
        $headers = ['Authorization' => 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken];

        $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'execute_tools',
                'arguments' => [
                    'calls' => [
                        ['name' => 'rename-server', 'arguments' => [
                            'server' => $server->uuid,
                            'name' => 'MCP Renamed Server',
                        ]],
                    ],
                ],
            ], ['Mcp-Name' => 'execute_tools'])
            ->assertOk();

        $this->assertSame('MCP Renamed Server', $server->refresh()->name);
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'server:settings.rename',
            'api_key_id' => $token->accessToken->id,
            'is_mcp' => true,
        ]);
    }

    public function testInitializeSucceedsWithAnAccountApiKey(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $token = $user->createToken('mcp', []);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken)
            ->postJson('/mcp', $this->initializePayload())
            ->assertOk();

        $response->assertJsonPath('result.serverInfo.name', 'Hydrodactyl');
    }

    public function testToolSearchReturnsSchemasAndExecuteToolsCallsThem(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $headers = $this->tokenHeaders($user);

        $search = $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'search_tools',
                'arguments' => ['query' => 'get-server-resources'],
            ], ['Mcp-Name' => 'search_tools'])
            ->assertOk();

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $search->json('result.content.0.text'), true);
        $tool = collect($payload['tools'])->firstWhere('name', 'get-server-resources');

        $this->assertIsArray($tool);
        $this->assertArrayHasKey('title', $tool);
        $this->assertArrayHasKey('inputSchema', $tool);
        $this->assertArrayHasKey('properties', $tool['inputSchema']);
        $this->assertArrayHasKey('outputSchema', $tool);
        $this->assertArrayHasKey('properties', $tool['outputSchema']);

        $execute = $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'execute_tools',
                'arguments' => [
                    'calls' => [
                        ['name' => 'list-servers', 'arguments' => ['limit' => 1]],
                    ],
                ],
            ], ['Mcp-Name' => 'execute_tools'])
            ->assertOk();

        $body = $execute->streamedContent();
        preg_match_all('/^data: (.+)$/m', $body, $matches);
        $this->assertNotEmpty($matches[1], $body);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) end($matches[1]), true);

        /** @var array<string, mixed> $result */
        $result = json_decode((string) $payload['result']['content'][0]['text'], true);
        $this->assertTrue($result['ok']);
        $this->assertSame('list-servers', $result['results'][0]['name']);
    }
}
