<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Node;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the nodes configured on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListNodesTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $query = Node::query()->with('location')->withCount('servers');

        $search = trim((string) ($request->get('search') ?? ''));
        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $locationId = $request->get('location_id');
        if (!is_null($locationId)) {
            $query->where('location_id', (int) $locationId);
        }

        $total = (clone $query)->count();
        $limit = min(max((int) $request->get('limit', 50), 1), 100);
        $offset = max((int) $request->get('offset', 0), 0);

        $nodes = $query->orderBy('id')->offset($offset)->limit($limit)->get();

        return Response::structured([
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'nodes' => $nodes->map(fn (Node $node) => AdminPresenter::node($node))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Match against the node name.'),
            'location_id' => $schema->integer()->description('Only list nodes in this location.'),
            'limit' => $schema->integer()->description('Maximum number of nodes to return (1-100).')->default(50),
            'offset' => $schema->integer()->description('Number of nodes to skip.')->default(0),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->integer(),
            'limit' => $schema->integer(),
            'offset' => $schema->integer(),
            'nodes' => $schema->array()->items($schema->object()),
        ];
    }
}
