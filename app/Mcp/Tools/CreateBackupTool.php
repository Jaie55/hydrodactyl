<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Backup;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\BackupGateway;
use Pterodactyl\Mcp\Support\BackupPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Create a backup for a server.')]
class CreateBackupTool extends ServerTool
{
    public function __construct(ServerAccess $access, private BackupGateway $backups)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_BACKUP_CREATE, true);

        $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'ignored' => ['sometimes', 'array'],
            'ignored.*' => ['string', 'max:4096'],
            'is_locked' => ['sometimes', 'boolean'],
        ]);

        $name = $request->get('name');
        $name = is_string($name) ? $name : null;

        $ignored = array_values(array_filter(
            (array) $request->get('ignored', []),
            fn ($value) => is_string($value) && $value !== ''
        ));

        $locked = (bool) $request->get('is_locked', false)
            && $user->can(Permission::ACTION_BACKUP_DELETE, $server);

        if ($locked) {
            $this->recordPermissionCheck($server, Permission::ACTION_BACKUP_DELETE);
        }

        if ($this->backups->isElytra($server)) {
            $result = $this->backups->submitElytra($server, 'backup_create', [
                'operation' => 'create',
                'adapter' => $server->node->backupDisk,
                'ignored' => implode(PHP_EOL, $ignored),
                'name' => $name,
                'is_locked' => $locked,
            ], $user);

            Activity::event('backup:create')
                ->subject($server)
                ->property(['backup_name' => $name, 'job_id' => $result['job_id'] ?? null])
                ->log();

            return Response::structured([
                'uuid' => $server->uuid,
                'job' => $result,
            ]);
        }

        /** @var Backup $backup */
        $backup = $this->backups->initiator($server)
            ->setIgnoredFiles($ignored)
            ->setIsLocked($locked)
            ->handle($server, $name);

        Activity::event('server:backup.start')
            ->subject($server, $backup)
            ->property(['name' => $backup->name, 'locked' => $locked])
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'backup' => BackupPresenter::present($backup),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'name' => $schema->string()
                ->description('Optional backup name.'),
            'ignored' => $schema->array()
                ->description('Files or directories to exclude from the backup.')
                ->items($schema->string())
                ->default([]),
            'is_locked' => $schema->boolean()
                ->description('Lock the backup after creation. Requires backup.delete.')
                ->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
