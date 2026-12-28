<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Illuminate\Validation\Rule;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Servers\ServerTransferService;

#[Description('Transfer a server to another node. Requires a root administrator and a reachable daemon.')]
#[IsDestructive]
class TransferServerTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private ServerTransferService $transfers,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $server = $this->server($request);

        $nodeId = (int) $request->get('node_id');
        $allocationId = (int) $request->get('allocation_id');

        $validated = $request->validate([
            'node_id' => ['required', 'integer', 'exists:nodes,id'],
            'allocation_id' => [
                'required',
                'integer',
                Rule::exists('allocations', 'id')->where('node_id', $nodeId)->whereNull('server_id'),
            ],
            'allocation_additional' => ['nullable', 'array'],
            'allocation_additional.*' => [
                'integer',
                Rule::exists('allocations', 'id')->where('node_id', $nodeId)->whereNull('server_id'),
            ],
        ]);

        if ((int) $validated['node_id'] === (int) $server->node_id) {
            throw new DisplayException(__('admin.server.exceptions.transfer_same_node'));
        }

        if ($this->dryRun($request)) {
            $additional = array_map('intval', $validated['allocation_additional'] ?? []);
            $this->transfers->validate($server, (int) $validated['node_id'], (int) $validated['allocation_id'], $additional);

            return $this->dryRunResponse([
                'server_uuid' => $server->uuid,
                'node_id' => (int) $validated['node_id'],
                'allocation_id' => (int) $validated['allocation_id'],
                'allocation_additional' => $additional,
                'status' => 'would_transfer',
            ]);
        }

        $transfer = $this->transfers->handle(
            $server,
            (int) $validated['node_id'],
            (int) $validated['allocation_id'],
            array_map('intval', $validated['allocation_additional'] ?? []),
        );

        return Response::structured([
            'server' => AdminPresenter::server($server->fresh()),
            'transfer' => [
                'id' => $transfer->id,
                'old_node' => $transfer->old_node,
                'new_node' => $transfer->new_node,
                'old_allocation' => $transfer->old_allocation,
                'new_allocation' => $transfer->new_allocation,
                'created_at' => $transfer->created_at->toAtomString(),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()->description('The UUID of the server.')->required(),
            'node_id' => $schema->integer()->description('Target node ID.')->required(),
            'allocation_id' => $schema->integer()->description('Primary allocation ID on the target node.')->required(),
            'allocation_additional' => $schema->array()
                ->description('Extra allocation IDs on the target node.')
                ->items($schema->integer())
                ->default([]),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the transfer without moving the server.')
                ->default(false),
        ];
    }
}
