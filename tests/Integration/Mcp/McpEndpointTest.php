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
}
