<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\DatabasePresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Databases\DatabasePasswordService;

#[Description('Rotate the password of a server database.')]
class RotateDatabasePasswordTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private DatabasePasswordService $passwords,
        private DatabasePresenter $presenter,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_DATABASE_UPDATE, true);
        $database = $this->access->database($server, (int) $request->get('database_id'));

        $this->passwords->handle($database);
        $database->refresh();

        Activity::event('server:database.rotate-password')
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
            'database_id' => $schema->integer()
                ->description('The database ID, as returned by list-databases.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Accepted for schema consistency; this tool returns credentials and is not cached, so a retry rotates the password again.')
                ->max(255),
        ];
    }
}
