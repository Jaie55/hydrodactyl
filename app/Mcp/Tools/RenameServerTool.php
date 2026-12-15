<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Repositories\Eloquent\ServerRepository;

#[Description('Rename a server or change its description.')]
class RenameServerTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ServerRepository $servers)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_SETTINGS_RENAME, true);

        $validated = $request->validate([
            'name' => Server::getRules()['name'],
            'description' => ['nullable', 'string'],
        ]);

        $name = $validated['name'];
        $description = array_key_exists('description', $validated)
            ? (string) $validated['description']
            : $server->description;

        $this->servers->update($server->id, [
            'name' => $name,
            'description' => $description,
        ]);

        if ($server->name !== $name) {
            Activity::event('server:settings.rename')
                ->subject($server)
                ->property(['old' => $server->name, 'new' => $name])
                ->log();
        }

        if ($server->description !== $description) {
            Activity::event('server:settings.description')
                ->subject($server)
                ->property(['old' => $server->description, 'new' => $description])
                ->log();
        }

        return Response::structured([
            'uuid' => $server->uuid,
            'name' => $name,
            'description' => $description,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'name' => $schema->string()
                ->description('The new server name.')
                ->required(),
            'description' => $schema->string()
                ->description('The new server description. Omit to keep the current one.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
