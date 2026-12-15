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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Pterodactyl\Services\Backups\DownloadLinkService;

#[Description('Return a signed download URL for a server backup.')]
#[IsReadOnly]
class DownloadBackupTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DownloadLinkService $downloads)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_BACKUP_DOWNLOAD, true);
        $backup = $this->access->backup($server, (string) $request->get('backup_uuid'));

        $url = $this->downloads->handle($backup, $user);

        Activity::event('server:backup.download')
            ->subject($server, $backup)
            ->property('name', $backup->name)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'backup_uuid' => $backup->uuid,
            'url' => $url,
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
        ];
    }
}
