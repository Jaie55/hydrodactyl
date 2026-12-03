<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the files and folders in a server directory.')]
#[IsReadOnly]
class ListFilesTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_READ, true);
        $directory = (string) ($request->get('directory') ?? '/');

        $contents = $this->daemon->files($server)->setServer($server)->getDirectory($directory);

        $limit = min(max((int) $request->get('limit', 100), 1), 1000);
        $offset = max((int) $request->get('offset', 0), 0);
        $total = count($contents);

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $directory,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => ($offset + $limit) < $total,
            'files' => array_map(fn (array $file) => [
                'name' => $file['name'] ?? null,
                'size' => $file['size'] ?? 0,
                'mode' => $file['mode'] ?? null,
                'mode_bits' => $file['mode_bits'] ?? null,
                'is_file' => $file['file'] ?? true,
                'is_symlink' => $file['symlink'] ?? false,
                'mimetype' => $file['mime'] ?? 'application/octet-stream',
                'created_at' => $file['created'] ?? null,
                'modified_at' => $file['modified'] ?? null,
            ], array_slice($contents, $offset, $limit)),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'directory' => $schema->string()
                ->description('Absolute directory path from the server root.')
                ->default('/'),
            'limit' => $schema->integer()
                ->description('Maximum number of entries to return (1-1000).')
                ->default(100),
            'offset' => $schema->integer()
                ->description('Number of entries to skip.')
                ->default(0),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'directory' => $schema->string(),
            'total' => $schema->integer(),
            'limit' => $schema->integer(),
            'offset' => $schema->integer(),
            'has_more' => $schema->boolean(),
            'files' => $schema->array()->items($schema->object([
                'name' => $schema->string()->nullable(),
                'size' => $schema->integer(),
                'mode' => $schema->string()->nullable(),
                'mode_bits' => $schema->string()->nullable(),
                'is_file' => $schema->boolean(),
                'is_symlink' => $schema->boolean(),
                'mimetype' => $schema->string(),
                'created_at' => $schema->string()->nullable(),
                'modified_at' => $schema->string()->nullable(),
            ])),
        ];
    }
}
