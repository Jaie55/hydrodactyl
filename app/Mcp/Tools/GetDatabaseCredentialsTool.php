<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\DatabasePresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read the connection credentials for a server database.')]
#[IsReadOnly]
class GetDatabaseCredentialsTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DatabasePresenter $presenter)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_DATABASE_VIEW_PASSWORD, true);
        $database = $this->access->database($server, (int) $request->get('database_id'));

        return Response::structured([
            'uuid' => $server->uuid,
            'database' => $this->presenter->present($user, $server, $database, true),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'database_id' => $schema->integer()
                ->description('The database ID, as returned by list-databases.')
                ->required(),
        ];
    }
}
