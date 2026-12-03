<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get a node by ID or UUID. Requires a root administrator.')]
#[IsReadOnly]
class GetNodeTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));
        $node->loadCount(['servers', 'allocations']);

        return Response::structured([
            'node' => AdminPresenter::node($node) + [
                'allocations_count' => (int) $node->allocations_count,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->string()
                ->description('Node ID or UUID.')
                ->required(),
        ];
    }
}
