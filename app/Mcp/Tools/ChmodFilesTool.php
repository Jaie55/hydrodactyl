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

#[Description('Change the permissions of files on a server.')]
#[IsDestructive]
class ChmodFilesTool extends ServerTool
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
            'files' => ['required', 'array', 'min:1'],
            'files.*.file' => ['required', 'string', 'max:4096'],
            'files.*.mode' => ['required', 'string', 'regex:/^[0-7]{3,4}$/'],
        ]);

        $root = (string) ($request->get('root') ?? '/');
        $files = array_values((array) $request->get('files', []));

        $this->daemon->files($server)->setServer($server)->chmodFiles($root, $files);

        Activity::event('server:file.chmod')
            ->subject($server)
            ->property('directory', $root)
            ->property('files', $files)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $root,
            'files' => $files,
            'status' => 'changed',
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
                ->description('Files and their new octal modes.')
                ->items($schema->object([
                    'file' => $schema->string()->description('File name.')->required(),
                    'mode' => $schema->string()->description('Octal mode, for example 644.')->required(),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
