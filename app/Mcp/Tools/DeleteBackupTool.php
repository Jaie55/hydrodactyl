<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\BackupGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete a server backup.')]
#[IsDestructive]
class DeleteBackupTool extends ServerTool
{
    public function __construct(ServerAccess $access, private BackupGateway $backups)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_BACKUP_DELETE, true);
        $backup = $this->access->backup($server, (string) $request->get('backup_uuid'));

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'uuid' => $server->uuid,
                'backup_uuid' => $backup->uuid,
                'status' => 'would_delete',
            ]);
        }

        if ($this->backups->isElytra($server)) {
            $result = $this->backups->submitElytra($server, 'backup_delete', [
                'operation' => 'delete',
                'backup_uuid' => $backup->uuid,
                'snapshot_id' => $backup->snapshot_id,
            ], $user);

            Activity::event('backup:delete')
                ->subject($server)
                ->property(['backup_name' => $backup->name, 'job_id' => $result['job_id'] ?? null])
                ->log();

            return Response::structured([
                'uuid' => $server->uuid,
                'job' => $result,
            ]);
        }

        $this->backups->deleter($server)->handle($backup);

        Activity::event('server:backup.delete')
            ->subject($server, $backup)
            ->property(['name' => $backup->name, 'failed' => !$backup->is_successful])
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'backup_uuid' => $backup->uuid,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'backup_uuid' => $schema->string()
                ->description('The backup UUID, as returned by list-backups.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without removing the backup.')
                ->default(false),
        ];
    }
}
