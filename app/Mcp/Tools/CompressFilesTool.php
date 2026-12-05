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

#[Description('Compress files into an archive on a server.')]
class CompressFilesTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_ARCHIVE, true);
        $request->validate([
            'root' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'string', 'max:255'],
        ]);

        $root = (string) ($request->get('root') ?? '/');
        $files = array_values((array) $request->get('files', []));

        $file = $this->daemon->files($server)->setServer($server)->compressFiles($root, $files);

        Activity::event('server:file.compress')
            ->subject($server)
            ->property('directory', $root)
            ->property('files', $files)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $root,
            'file' => [
                'name' => $file['name'] ?? null,
                'size' => $file['size'] ?? 0,
                'mode' => $file['mode'] ?? null,
                'is_file' => $file['file'] ?? true,
                'mimetype' => $file['mime'] ?? 'application/octet-stream',
                'created_at' => $file['created'] ?? null,
                'modified_at' => $file['modified'] ?? null,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'root' => $schema->string()
                ->description('Directory containing the files.')
                ->default('/'),
            'files' => $schema->array()
                ->description('File or directory names to include in the archive.')
                ->items($schema->string())
                ->min(1)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
