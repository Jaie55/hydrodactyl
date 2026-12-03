<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the game servers the authenticated account can access.')]
#[IsReadOnly]
class ListServersTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $all = (bool) $request->get('all', false);

        if ($all && !$user->root_admin) {
            throw new DisplayException(__('exceptions.mcp.root_admin_only'));
        }

        $query = Server::query()->with(['node', 'egg', 'allocation']);

        if (!$all) {
            $query->whereIn('servers.id', $user->accessibleServers()->select('servers.id'));
        }

        $total = (clone $query)->count();
        $limit = min(max((int) $request->get('limit', 50), 1), 100);
        $offset = max((int) $request->get('offset', 0), 0);

        $servers = $query
            ->orderBy('servers.name')
            ->offset($offset)
            ->limit($limit)
            ->get();

        return Response::structured([
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'servers' => $servers->map(fn (Server $server) => [
                'uuid' => $server->uuid,
                'uuid_short' => $server->uuidShort,
                'name' => $server->name,
                'description' => $server->description,
                'status' => $server->status,
                'is_suspended' => $server->isSuspended(),
                'node' => $server->node->name,
                'daemon_type' => $server->node->daemonType,
                'egg' => $server->egg->name,
                'limits' => [
                    'memory' => $server->memory,
                    'disk' => $server->disk,
                    'cpu' => $server->cpu,
                ],
                'created_at' => $server->created_at?->toAtomString(),
            ])->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'all' => $schema->boolean()
                ->description('List every server on the panel. Only available to root administrators.')
                ->default(false),
            'limit' => $schema->integer()
                ->description('Maximum number of servers to return (1-100).')
                ->default(50),
            'offset' => $schema->integer()
                ->description('Number of servers to skip.')
                ->default(0),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->integer(),
            'limit' => $schema->integer(),
            'offset' => $schema->integer(),
            'servers' => $schema->array()->items($schema->object([
                'uuid' => $schema->string(),
                'uuid_short' => $schema->string(),
                'name' => $schema->string(),
                'description' => $schema->string()->nullable(),
                'status' => $schema->string()->nullable(),
                'is_suspended' => $schema->boolean(),
                'node' => $schema->string(),
                'daemon_type' => $schema->string(),
                'egg' => $schema->string(),
                'limits' => $schema->object([
                    'memory' => $schema->integer(),
                    'disk' => $schema->integer(),
                    'cpu' => $schema->integer(),
                ]),
                'created_at' => $schema->string()->nullable(),
            ])),
        ];
    }
}
