<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class McpEndpointTest extends ClientApiIntegrationTestCase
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
        $this->assertSame('list-servers', $tools[0]['name']);
    }

    public function testModernToolCallRequiresMatchingNameHeader(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $headers = $this->tokenHeaders($user);

        $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'list-servers',
                'arguments' => ['limit' => 1],
            ], ['Mcp-Name' => 'wrong-tool'])
            ->assertStatus(400)
            ->assertJsonPath('error.code', -32020);

        $response = $this->withHeaders($headers)
            ->modernRequest('tools/call', [
                'name' => 'list-servers',
                'arguments' => ['limit' => 1],
            ], ['Mcp-Name' => 'list-servers'])
            ->assertOk();

        $response->assertJsonPath('result.resultType', 'complete')
            ->assertJsonPath('result.structuredContent.total', 0);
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

    public function testModernToolsListHidesToolsOutsideMcpScopes(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create(['root_admin' => true]);
        $readToken = $user->createToken('mcp-read', [], ['read']);

        $readResponse = $this->withHeader('Authorization', 'Bearer ' . $readToken->accessToken->identifier . $readToken->plainTextToken)
            ->modernRequest('tools/list')
            ->assertOk();

        /** @var array<int, array<string, mixed>> $readTools */
        $readTools = $readResponse->json('result.tools');
        $readNames = array_column($readTools, 'name');

        $this->assertContains('list-servers', $readNames);
        $this->assertNotContains('send-power-action', $readNames);
        $this->assertNotContains('list-users', $readNames);
    }

    public function testModernToolsListShowsAdminToolsForAdminScope(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $admin */
        $admin = User::factory()->create(['root_admin' => true]);
        $adminToken = $admin->createToken('mcp-admin', [], ['admin']);

        $adminResponse = $this->withHeader('Authorization', 'Bearer ' . $adminToken->accessToken->identifier . $adminToken->plainTextToken)
            ->modernRequest('tools/list')
            ->assertOk();

        /** @var array<int, array<string, mixed>> $adminTools */
        $adminTools = $adminResponse->json('result.tools');
        $names = array_column($adminTools, 'name');

        $this->assertContains('send-power-action', $names);
        $this->assertContains('list-users', $names);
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

    public function testToolsListExposesOutputSchemas(): void
    {
        config()->set('pterodactyl.mcp.enabled', true);

        /** @var User $user */
        $user = User::factory()->create();
        $token = $user->createToken('mcp', []);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token->accessToken->identifier . $token->plainTextToken)
            ->postJson('/mcp', [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'tools/list',
                'params' => [],
            ])
            ->assertOk();

        /** @var array<int, array<string, mixed>> $tools */
        $tools = $response->json('result.tools');
        $this->assertIsArray($tools, (string) $response->getContent());
        $this->assertSame('list-servers', $tools[0]['name']);

        $tool = collect($tools)->firstWhere('name', 'get-server-resources');

        $this->assertIsArray($tool);
        $this->assertArrayHasKey('outputSchema', $tool);
        $this->assertArrayHasKey('properties', $tool['outputSchema']);
    }
}
