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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read a text file from a server. Large files are truncated to max_bytes.')]
#[IsReadOnly]
class ReadFileTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_READ_CONTENT, true);
        $request->validate([
            'file' => ['required', 'string', 'max:4096'],
            'max_bytes' => ['sometimes', 'integer', 'min:1'],
        ]);

        $file = (string) $request->get('file');

        $maxEditSize = (int) config('pterodactyl.files.max_edit_size');
        $maxBytes = min(max((int) $request->get('max_bytes', 262144), 1024), $maxEditSize);

        $content = $this->daemon->files($server)->setServer($server)->getContent($file, $maxEditSize);

        $truncated = strlen($content) > $maxBytes;
        if ($truncated) {
            $content = mb_strcut($content, 0, $maxBytes, 'UTF-8');
        }

        Activity::event('server:file.read')->subject($server)->property('file', $file)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'file' => $file,
            'content' => $content,
            'truncated' => $truncated,
            'max_bytes' => $maxBytes,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'file' => $schema->string()
                ->description('Absolute file path from the server root.')
                ->required(),
            'max_bytes' => $schema->integer()
                ->description('Maximum number of bytes to return. Defaults to 256 KiB.')
                ->default(262144),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'file' => $schema->string(),
            'content' => $schema->string(),
            'truncated' => $schema->boolean(),
            'max_bytes' => $schema->integer(),
        ];
    }
}
