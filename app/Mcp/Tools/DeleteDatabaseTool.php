<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Databases\DatabaseManagementService;

#[Description('Delete a server database and its database user.')]
#[IsDestructive]
class DeleteDatabaseTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DatabaseManagementService $databases)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_DATABASE_DELETE, true);
        $database = $this->access->database($server, (int) $request->get('database_id'));

        $name = $database->database;

        if ($this->dryRun($request)) {
            $preview = [
                'uuid' => $server->uuid,
                'database_id' => (int) $request->get('database_id'),
                'status' => 'would_delete',
            ];

            if ($user->can(Permission::ACTION_DATABASE_READ, $server)) {
                $preview['database'] = $name;
            }

            return $this->dryRunResponse($preview);
        }

        $this->databases->delete($database);

        Activity::event('server:database.delete')
            ->subject($server, $database)
            ->property('name', $name)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'database_id' => (int) $request->get('database_id'),
            'status' => 'deleted',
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
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without dropping the database.')
                ->default(false),
        ];
    }
}
