<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Nodes\NodeDeletionService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete a node. Requires a root administrator.')]
#[IsDestructive]
class DeleteNodeTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private NodeDeletionService $nodes,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));

        if ($this->dryRun($request)) {
            if (\Pterodactyl\Models\Server::query()->where('node_id', $node->id)->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.node.servers_attached'));
            }

            return $this->dryRunResponse([
                'node_id' => $node->id,
                'status' => 'would_delete',
            ]);
        }

        $this->nodes->handle($node);

        return Response::structured([
            'node_id' => $node->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])
                ->description('Node ID or UUID.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
