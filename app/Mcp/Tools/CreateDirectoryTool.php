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

#[Description('Create a directory inside a server.')]
class CreateDirectoryTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_CREATE, true);

        $request->validate([
            'root' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $root = (string) ($request->get('root') ?? '/');
        $name = (string) $request->get('name');

        $this->daemon->files($server)->setServer($server)->createDirectory($name, $root);

        Activity::event('server:file.create-directory')
            ->subject($server)
            ->property('name', $name)
            ->property('directory', $root)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $root,
            'name' => $name,
            'status' => 'created',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'root' => $schema->string()
                ->description('Directory in which to create the folder.')
                ->default('/'),
            'name' => $schema->string()
                ->description('Name of the folder to create.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
