<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read the newest log file in /logs, or an explicit file path, and return the last lines.')]
#[IsReadOnly]
class GetServerLogsTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_READ_CONTENT, true);

        $maxEditSize = (int) config('pterodactyl.files.max_edit_size');
        $maxBytes = 64 * 1024;
        $limit = min(max((int) $request->get('lines', 200), 1), 2000);

        $path = $request->get('path');
        $modified = null;
        $size = null;

        if (is_null($path)) {
            $contents = $this->daemon->files($server)->setServer($server)->getDirectory('/logs');
            $entry = collect($contents)
                ->filter(fn (array $file) => ($file['file'] ?? true) === true)
                ->sortByDesc(fn (array $file) => $file['modified'] ?? '')
                ->first();

            if (is_null($entry)) {
                throw new DisplayException(__('exceptions.mcp.logs_missing'));
            }

            $path = '/logs/' . $entry['name'];
            $modified = $entry['modified'] ?? null;
            $size = $entry['size'] ?? null;
        }

        $content = $this->daemon->files($server)->setServer($server)->getContent((string) $path, $maxEditSize);

        $size ??= strlen($content);

        $truncated = strlen($content) > $maxBytes;
        if ($truncated) {
            $content = mb_strcut($content, max(0, strlen($content) - $maxBytes), $maxBytes, 'UTF-8');
        }

        $allLines = preg_split('/\r\n|\r|\n/', rtrim($content, "\r\n")) ?: [];
        $tail = array_slice($allLines, -$limit);

        Activity::event('server:file.read')->subject($server)->property('file', $path)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'path' => $path,
            'modified_at' => $modified,
            'size_bytes' => $size,
            'truncated' => $truncated,
            'lines' => count($tail),
            'content' => implode("\n", $tail),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'path' => $schema->string()
                ->description('Absolute path to a log file. Defaults to the newest file in /logs.'),
            'lines' => $schema->integer()
                ->description('Number of trailing lines to return (1-2000).')
                ->default(200),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'path' => $schema->string(),
            'modified_at' => $schema->string()->nullable(),
            'size_bytes' => $schema->integer(),
            'truncated' => $schema->boolean(),
            'lines' => $schema->integer(),
            'content' => $schema->string(),
        ];
    }
}
