<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Egg;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the eggs configured on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListEggsTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $query = Egg::query()->withCount('servers');

        $nestId = $request->get('nest_id');
        if (!is_null($nestId)) {
            $query->where('nest_id', (int) $nestId);
        }

        $search = trim((string) ($request->get('search') ?? ''));
        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $total = (clone $query)->count();
        $limit = min(max((int) $request->get('limit', 50), 1), 100);
        $offset = max((int) $request->get('offset', 0), 0);

        $eggs = $query->orderBy('name')->offset($offset)->limit($limit)->get();

        return Response::structured([
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'eggs' => $eggs->map(fn (Egg $egg) => AdminPresenter::egg($egg))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'nest_id' => $schema->integer()->description('Only list eggs in this nest.'),
            'search' => $schema->string()->description('Match against the egg name.'),
            'limit' => $schema->integer()->description('Maximum number of eggs to return (1-100).')->default(50),
            'offset' => $schema->integer()->description('Number of eggs to skip.')->default(0),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->integer(),
            'limit' => $schema->integer(),
            'offset' => $schema->integer(),
            'eggs' => $schema->array()->items($schema->object()),
        ];
    }
}
