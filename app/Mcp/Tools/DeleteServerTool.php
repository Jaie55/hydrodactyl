<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Servers\ServerDeletionService;

#[Description('Delete a server from the panel. Requires a root administrator.')]
#[IsDestructive]
class DeleteServerTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private ServerDeletionService $servers,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $server = $this->server($request);

        $force = (bool) $request->get('force', false);

        $this->servers->withForce($force)->handle($server);

        return Response::structured([
            'server_uuid' => $server->uuid,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-admin-servers.')
                ->required(),
            'force' => $schema->boolean()
                ->description('Delete from the panel even if the daemon cannot be reached.')
                ->default(false),
        ];
    }
}
