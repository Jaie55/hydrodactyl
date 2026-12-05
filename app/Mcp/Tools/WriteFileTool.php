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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Create or overwrite a file on a server with the given text content.')]
#[IsDestructive]
class WriteFileTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_CREATE, true);

        $request->validate([
            'file' => ['required', 'string', 'max:4096'],
            'content' => ['present', 'string'],
        ]);

        $file = (string) $request->get('file');
        $content = (string) $request->get('content');
        $maxBytes = (int) config('pterodactyl.files.max_edit_size');

        if (strlen($content) > $maxBytes) {
            throw new DisplayException(__('exceptions.mcp.content_too_large', ['bytes' => $maxBytes]));
        }

        $this->daemon->files($server)->setServer($server)->putContent($file, $content);

        Activity::event('server:file.write')->subject($server)->property('file', $file)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'file' => $file,
            'bytes' => strlen($content),
            'status' => 'written',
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
            'content' => $schema->string()
                ->description('The full text content to write.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
