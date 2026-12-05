<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Rename or move a file inside a server directory.')]
#[IsDestructive]
class RenameFileTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_UPDATE, true);

        $request->validate([
            'root' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'from' => ['required', 'string', 'max:4096'],
            'to' => ['required', 'string', 'max:4096'],
        ]);

        $root = (string) ($request->get('root') ?? '/');
        $from = (string) $request->get('from');
        $to = (string) $request->get('to');

        $files = [['from' => $from, 'to' => $to]];

        $this->daemon->files($server)->setServer($server)->renameFiles($root, $files);

        Activity::event('server:file.rename')
            ->subject($server)
            ->property('directory', $root)
            ->property('files', $files)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $root,
            'from' => $from,
            'to' => $to,
            'status' => 'renamed',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'root' => $schema->string()
                ->description('Directory containing the file.')
                ->default('/'),
            'from' => $schema->string()
                ->description('Current file name.')
                ->required(),
            'to' => $schema->string()
                ->description('New file name.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
