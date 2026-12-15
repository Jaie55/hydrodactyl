<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Servers\StartupCommandUpdateService;

#[Description('Update the raw startup command of a server.')]
class UpdateStartupCommandTool extends ServerTool
{
    public function __construct(ServerAccess $access, private StartupCommandUpdateService $commands)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_STARTUP_COMMAND, true);
        $validated = $request->validate([
            'startup' => ['required', 'string', 'min:1', 'max:10000'],
        ]);
        $startup = $validated['startup'];

        $server = $this->commands->handle($server, $startup);

        return Response::structured([
            'uuid' => $server->uuid,
            'startup_command' => $startup,
            'raw_startup_command' => $server->startup,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'startup' => $schema->string()
                ->description('The raw startup command, including variable placeholders.')
                ->min(1)
                ->max(10000)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
