<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\DatabasePresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the databases assigned to a server.')]
#[IsReadOnly]
class ListDatabasesTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DatabasePresenter $presenter)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_DATABASE_READ, true);

        $databases = $server->databases()->with('host')->get();

        return Response::structured([
            'uuid' => $server->uuid,
            'databases' => $databases
                ->map(fn (Database $database) => $this->presenter->present($user, $server, $database))
                ->values()
                ->all(),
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
            'databases' => $schema->array()->items($schema->object([
                'id' => $schema->integer(),
                'name' => $schema->string(),
                'username' => $schema->string(),
                'host' => $schema->object([
                    'address' => $schema->string(),
                    'port' => $schema->integer(),
                ]),
                'connections_from' => $schema->string(),
                'max_connections' => $schema->integer()->nullable(),
            ])),
        ];
    }
}
