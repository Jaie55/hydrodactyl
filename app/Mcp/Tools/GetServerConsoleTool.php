<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Carbon\CarbonImmutable;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Enums\Daemon\JwtScope;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Services\Nodes\NodeJWTService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Pterodactyl\Services\Servers\GetUserPermissionsService;

#[Description('Return a short-lived WebSocket URL and token for the live server console.')]
#[IsReadOnly]
class GetServerConsoleTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private NodeJWTService $jwt,
        private GetUserPermissionsService $permissions,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_WEBSOCKET_CONNECT, true);

        $expires = CarbonImmutable::now()->addMinutes(10);

        $token = $this->jwt
            ->setExpiresAt($expires)
            ->setUser($user)
            ->setClaims([
                'server_uuid' => $server->uuid,
                'permissions' => $this->permissions->handle($server, $user),
            ])
            ->setScopes(JwtScope::Websocket)
            ->handle($server->node, $user->id . $server->uuid);

        $socket = str_replace(
            ['https://', 'http://'],
            ['wss://', 'ws://'],
            $server->node->getBrowserConnectionAddress()
        );

        return Response::structured([
            'uuid' => $server->uuid,
            'socket' => $socket . sprintf('/api/servers/%s/ws', $server->uuid),
            'token' => $token->toString(),
            'expires_at' => $expires->toAtomString(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'socket' => $schema->string(),
            'token' => $schema->string(),
            'expires_at' => $schema->string(),
        ];
    }
}
