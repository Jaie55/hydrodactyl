<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Database;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\DatabasePresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Databases\DeployServerDatabaseService;

#[Description('Create a database for a server.')]
class CreateDatabaseTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private DeployServerDatabaseService $databases,
        private DatabasePresenter $presenter,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_DATABASE_CREATE, true);

        $validated = Validator::make([
            'database' => $request->get('database'),
            'remote' => $request->get('remote', '%'),
        ], [
            'database' => ['required', 'alpha_dash', 'min:3', 'max:48'],
            'remote' => Database::getRulesForField('remote'),
        ])->validate();

        $database = $this->databases->handle($server, $validated);

        Activity::event('server:database.create')
            ->subject($server, $database)
            ->property('name', $database->database)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'database' => $this->presenter->present($user, $server, $database, true),
        ]);
    }

    protected function cacheable(): bool
    {
        return false;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'database' => $schema->string()
                ->description('Database name suffix, 3-48 characters (letters, numbers, dashes and underscores).')
                ->required(),
            'remote' => $schema->string()
                ->description('Host the database accepts connections from. Defaults to %.')
                ->default('%')
                ->max(191),
            'idempotency_key' => $schema->string()
                ->description('Accepted for schema consistency; this tool returns credentials and is not cached, so a retry repeats the operation.')
                ->max(255),
        ];
    }
}
