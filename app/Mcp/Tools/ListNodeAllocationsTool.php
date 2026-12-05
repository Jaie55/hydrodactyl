<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the allocations of a node. Requires a root administrator.')]
#[IsReadOnly]
class ListNodeAllocationsTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));

        $query = $node->allocations()->with('server:id,name');

        $ip = trim((string) ($request->get('ip') ?? ''));
        if ($ip !== '') {
            $query->where('ip', $ip);
        }

        $perPage = min(max((int) $request->get('per_page', 50), 1), 100);
        $page = max((int) $request->get('page', 1), 1);
        $paginator = $query->orderBy('ip')->orderBy('port')->paginate($perPage, ['*'], 'page', $page);

        return Response::structured([
            'node_id' => $node->id,
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'allocations' => collect($paginator->items())
                ->map(fn ($allocation) => AdminPresenter::allocation($allocation, true))
                ->values()
                ->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])->description('Node ID or UUID.')->required(),
            'ip' => $schema->string()->description('Only list allocations for this IP.'),
            'per_page' => $schema->integer()->description('Allocations per page (1-100).')->default(50),
            'page' => $schema->integer()->description('Page number, starting at 1.')->default(1),
        ];
    }
}
