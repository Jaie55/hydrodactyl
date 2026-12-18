<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;

#[Description('Update the alias of a node allocation. Requires a root administrator.')]
class UpdateNodeAllocationTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private AllocationRepositoryInterface $allocations,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));
        $allocation = $this->findAllocation($node, (int) $request->get('allocation_id'));

        $validated = $request->validate([
            'alias' => ['present', 'nullable', 'string', 'max:191'],
        ]);

        $this->allocations->update($allocation->id, [
            'ip_alias' => is_null($validated['alias']) ? null : $validated['alias'],
        ], false);

        return Response::structured([
            'allocation' => AdminPresenter::allocation($allocation->fresh()),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])->description('Node ID or UUID.')->required(),
            'allocation_id' => $schema->integer()->description('Allocation ID.')->required(),
            'alias' => $schema->string()->description('New alias. Send null to clear it.')->nullable()->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
