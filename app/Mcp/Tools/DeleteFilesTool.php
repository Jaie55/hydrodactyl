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

#[Description('Delete one or more files or directories from a server directory.')]
#[IsDestructive]
class DeleteFilesTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_DELETE, true);

        $request->validate([
            'root' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'string', 'max:255'],
        ]);

        $root = (string) ($request->get('root') ?? '/');
        $files = array_values((array) $request->get('files', []));

        if ($files === []) {
            throw new DisplayException(__('exceptions.mcp.files_required'));
        }

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'uuid' => $server->uuid,
                'directory' => $root,
                'files' => $files,
                'status' => 'would_delete',
            ]);
        }

        $this->daemon->files($server)->setServer($server)->deleteFiles($root, $files);

        Activity::event('server:file.delete')
            ->subject($server)
            ->property('directory', $root)
            ->property('files', $files)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'directory' => $root,
            'files' => $files,
            'status' => 'deleted',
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
                ->description('File or directory names to delete.')
                ->items($schema->string())
                ->min(1)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without changing any files.')
                ->default(false),
        ];
    }
}
