<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Enums\BackupAdapter;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\BackupGateway;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Backups\DownloadLinkService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Restore a server from a backup.')]
#[IsDestructive]
class RestoreBackupTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private BackupGateway $backups,
        private DownloadLinkService $downloads,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_BACKUP_RESTORE, true);
        $backup = $this->access->backup($server, (string) $request->get('backup_uuid'));
        $truncate = (bool) $request->get('truncate', false);

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'uuid' => $server->uuid,
                'backup_uuid' => $backup->uuid,
                'truncate' => $truncate,
                'status' => 'would_restore',
            ]);
        }

        if (!is_null($server->status)) {
            throw new DisplayException(__('exceptions.client.backups.restore_state_invalid'));
        }

        if (!$backup->is_successful && is_null($backup->completed_at)) {
            throw new DisplayException(__('exceptions.client.backups.restore_failed'));
        }

        if ($this->backups->isElytra($server)) {
            $result = $this->backups->submitElytra($server, 'backup_restore', [
                'operation' => 'restore',
                'backup_uuid' => $backup->uuid,
                'snapshot_id' => $backup->snapshot_id,
                'truncate_directory' => $truncate,
            ], $user);

            Activity::event('backup:restore')
                ->subject($server)
                ->property(['backup_name' => $backup->name, 'job_id' => $result['job_id'] ?? null])
                ->log();

            return Response::structured([
                'uuid' => $server->uuid,
                'job' => $result,
            ]);
        }

        $url = null;
        if ($backup->disk === BackupAdapter::S3) {
            $url = $this->downloads->handle($backup, $user);
        }

        Activity::event('server:backup.restore')
            ->subject($server, $backup)
            ->property(['name' => $backup->name, 'truncate' => $truncate])
            ->transaction(function () use ($server, $backup, $url, $truncate) {
                $server->update(['status' => Server::STATUS_RESTORING_BACKUP]);

                $this->backups->daemon($server)
                    ->setServer($server)
                    ->restore($backup, $url, $truncate);
            });

        return Response::structured([
            'uuid' => $server->uuid,
            'backup_uuid' => $backup->uuid,
            'status' => 'accepted',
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
            'truncate' => $schema->boolean()
                ->description('Delete files that are not present in the backup.')
                ->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the restore without changing the server.')
                ->default(false),
        ];
    }
}
