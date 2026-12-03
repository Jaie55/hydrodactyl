<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Nest;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the nests configured on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListNestsTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $query = Nest::query()->withCount('eggs');

        $search = trim((string) ($request->get('search') ?? ''));
        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $nests = $query->orderBy('name')->get();

        return Response::structured([
            'nests' => $nests->map(fn (Nest $nest) => AdminPresenter::nest($nest))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Match against the nest name.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'nests' => $schema->array()->items($schema->object()),
        ];
    }
}
