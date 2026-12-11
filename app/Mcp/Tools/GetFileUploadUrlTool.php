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

#[Description('Return a signed URL to upload files to a server.')]
class GetFileUploadUrlTool extends ServerTool
{
    public function __construct(ServerAccess $access, private NodeJWTService $jwt)
    {
        parent::__construct($access);
    }

    protected function cacheable(): bool
    {
        return false;
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_FILE_CREATE, true);

        $token = $this->jwt
            ->setExpiresAt(CarbonImmutable::now()->addMinutes(15))
            ->setUser($user)
            ->setClaims(['server_uuid' => $server->uuid])
            ->setScopes(JwtScope::FileUpload)
            ->handle($server->node, $user->id . $server->uuid);

        return Response::structured([
            'uuid' => $server->uuid,
            'url' => sprintf(
                '%s/upload/file?token=%s',
                $server->node->getBrowserConnectionAddress(),
                $token->toString()
            ),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
