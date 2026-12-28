<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Databases\Hosts\HostDeletionService;

#[Description('Delete a database host without databases. Requires a root administrator.')]
#[IsDestructive]
class DeleteDatabaseHostTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private HostDeletionService $hosts,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $host = $this->findDatabaseHost($request->get('database_host'));

        if ($this->dryRun($request)) {
            if (\Pterodactyl\Models\Database::query()->where('database_host_id', $host->id)->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.databases.delete_has_databases'));
            }

            return $this->dryRunResponse([
                'database_host_id' => $host->id,
                'status' => 'would_delete',
            ]);
        }

        $this->hosts->handle($host->id);

        return Response::structured([
            'database_host_id' => $host->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'database_host' => $schema->integer()->description('Database host ID.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
