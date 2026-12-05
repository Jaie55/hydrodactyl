<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Duplicate a file inside a server.')]
class CopyFileTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_CREATE, true);
        $request->validate([
            'location' => ['required', 'string', 'max:4096'],
        ]);

        $location = (string) $request->get('location');

        $this->daemon->files($server)->setServer($server)->copyFile($location);

        Activity::event('server:file.copy')->subject($server)->property('file', $location)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'location' => $location,
            'status' => 'copied',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'location' => $schema->string()
                ->description('Absolute path of the file to duplicate.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
