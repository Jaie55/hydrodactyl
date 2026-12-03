<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Backup;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\BackupPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the backups stored for a server.')]
#[IsReadOnly]
class ListBackupsTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_BACKUP_READ, true);

        $perPage = min(max((int) $request->get('per_page', 20), 1), 50);
        $page = max((int) $request->get('page', 1), 1);

        $paginator = $server->backups()
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::structured([
            'uuid' => $server->uuid,
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'backups' => collect($paginator->items())
                ->map(fn (Backup $backup) => BackupPresenter::present($backup))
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
            'per_page' => $schema->integer()->description('Backups per page (1-50).')->default(20),
            'page' => $schema->integer()->description('Page number, starting at 1.')->default(1),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'total' => $schema->integer(),
            'per_page' => $schema->integer(),
            'current_page' => $schema->integer(),
            'last_page' => $schema->integer(),
            'backups' => $schema->array()->items($schema->object([
                'uuid' => $schema->string(),
                'name' => $schema->string(),
                'is_successful' => $schema->boolean(),
                'is_locked' => $schema->boolean(),
                'is_automatic' => $schema->boolean(),
                'bytes' => $schema->integer(),
                'disk' => $schema->string(),
                'checksum' => $schema->string()->nullable(),
                'snapshot_id' => $schema->string()->nullable(),
                'created_at' => $schema->string(),
                'completed_at' => $schema->string()->nullable(),
            ])),
        ];
    }
}
