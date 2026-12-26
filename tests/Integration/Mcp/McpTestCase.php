<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Laravel\Mcp\Server\Tool;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Laravel\Mcp\Server\ToolInvoker;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Server\Testing\TestResponse;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

abstract class McpTestCase extends ClientApiIntegrationTestCase
{
    protected function attachDefaultKey(User $user): void
    {
        if (!is_null($user->currentAccessToken())) {
            return;
        }

        /** @var ApiKey $key */
        $key = ApiKey::factory()->create([
            'user_id' => $user->id,
            'key_type' => ApiKey::TYPE_ACCOUNT,
            'mcp_scopes' => ['read', 'write', 'destructive', 'admin'],
        ]);

        $user->withAccessToken($key);
    }

    /**
     * Invoke a tool directly. Production calls go through the tool search
     * catalog, but each tool keeps the same handler and scope checks.
     *
     * @param array<string, mixed> $arguments
     */
    protected function callMcpTool(User $user, Tool|string $tool, array $arguments = []): TestResponse
    {
        $tool = is_string($tool) ? $this->app->make($tool) : $tool;
        $this->attachDefaultKey($user);
        $this->actingAs($user);

        $request = new JsonRpcRequest(uniqid(), 'tools/call', [
            'name' => $tool->name(),
            'arguments' => $arguments,
        ]);

        $container = $this->app;
        $hadParent = $container->bound('mcp.request');
        $parent = $hadParent ? $container->make('mcp.request') : null;
        $container->instance('mcp.request', $request->toRequest());

        try {
            $response = (new ToolInvoker())->invoke($tool, $request);
        } finally {
            if ($hadParent) {
                $container->instance('mcp.request', $parent);
            } else {
                $container->forgetInstance('mcp.request');
            }
        }

        if ($response instanceof \Generator) {
            $responses = iterator_to_array($response);
            $response = $responses[array_key_last($responses)];
        }

        return new TestResponse($tool, $response);
    }
}
