<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search every server on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListAdminServersTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $query = Server::query()->with(['node', 'user', 'nest', 'egg', 'allocation']);

        $search = trim((string) ($request->get('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('uuid', 'like', "%{$search}%")
                    ->orWhere('uuidShort', 'like', "%{$search}%");
            });
        }

        foreach (['owner_id', 'node_id', 'nest_id', 'egg_id'] as $filter) {
            $value = $request->get($filter);
            if (!is_null($value)) {
                $query->where($filter, (int) $value);
            }
        }

        $total = (clone $query)->count();
        $limit = min(max((int) $request->get('limit', 50), 1), 100);
        $offset = max((int) $request->get('offset', 0), 0);

        $servers = $query->orderBy('id')->offset($offset)->limit($limit)->get();

        return Response::structured([
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'servers' => $servers->map(fn (Server $server) => AdminPresenter::server($server))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Match against the server name or UUID.'),
            'owner_id' => $schema->integer()->description('Only list servers owned by this user.'),
            'node_id' => $schema->integer()->description('Only list servers on this node.'),
            'nest_id' => $schema->integer()->description('Only list servers using this nest.'),
            'egg_id' => $schema->integer()->description('Only list servers using this egg.'),
            'limit' => $schema->integer()->description('Maximum number of servers to return (1-100).')->default(50),
            'offset' => $schema->integer()->description('Number of servers to skip.')->default(0),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->integer(),
            'limit' => $schema->integer(),
            'offset' => $schema->integer(),
            'servers' => $schema->array()->items($schema->object()),
        ];
    }
}
