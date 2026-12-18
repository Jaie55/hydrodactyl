<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete a mount. Requires a root administrator.')]
#[IsDestructive]
class DeleteMountTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $mount = $this->findMount($request->get('mount'));
        $serversCount = $mount->servers()->count();

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'mount_id' => $mount->id,
                'servers_count' => $serversCount,
                'status' => 'would_delete',
            ]);
        }

        if ($serversCount > 0) {
            throw new DisplayException(__('exceptions.mcp.mount_in_use'));
        }

        $mount->delete();

        return Response::structured([
            'mount_id' => $mount->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mount' => $schema->union(['string', 'integer'])->description('Mount ID or UUID.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
