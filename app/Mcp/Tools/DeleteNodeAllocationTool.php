<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Allocations\AllocationDeletionService;

#[Description('Delete an unassigned node allocation. Requires a root administrator.')]
#[IsDestructive]
class DeleteNodeAllocationTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private AllocationDeletionService $allocations,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));
        $allocation = $this->findAllocation($node, (int) $request->get('allocation_id'));

        if (!is_null($allocation->server_id)) {
            throw new DisplayException(__('exceptions.allocations.server_using'));
        }

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'node_id' => $node->id,
                'allocation_id' => $allocation->id,
                'status' => 'would_delete',
            ]);
        }

        $this->allocations->handle($allocation);

        return Response::structured([
            'node_id' => $node->id,
            'allocation_id' => $allocation->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])->description('Node ID or UUID.')->required(),
            'allocation_id' => $schema->integer()->description('Allocation ID.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
