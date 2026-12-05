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

#[Description('Extract an archive inside a server.')]
#[IsDestructive]
class DecompressFileTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_CREATE, true);
        $request->validate([
            'root' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'file' => ['required', 'string', 'max:4096'],
        ]);

        $root = (string) ($request->get('root') ?? '/');
        $file = (string) $request->get('file');

        $this->daemon->files($server)->setServer($server)->decompressFile($root, $file);

        Activity::event('server:file.decompress')
            ->subject($server)
            ->property('directory', $root)
            ->property('files', $file)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $root,
            'file' => $file,
            'status' => 'decompressed',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'root' => $schema->string()
                ->description('Directory containing the archive.')
                ->default('/'),
            'file' => $schema->string()
                ->description('Archive file name.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
