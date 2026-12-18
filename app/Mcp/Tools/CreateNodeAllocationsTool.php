<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Allocations\AssignmentService;

#[Description('Create allocations on a node. Requires a root administrator.')]
class CreateNodeAllocationsTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private AssignmentService $allocations,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));

        $validated = $request->validate([
            'allocation_ip' => ['required', 'string'],
            'allocation_alias' => ['sometimes', 'nullable', 'string', 'max:191'],
            'allocation_ports' => ['required', 'array', 'min:1'],
            'allocation_ports.*' => ['required', 'regex:/^\d{1,5}(-\d{1,5})?$/'],
        ]);

        $ports = array_values(array_map('strval', $validated['allocation_ports']));

        $result = $this->allocations->handle($node, [
            'allocation_ip' => $validated['allocation_ip'],
            'allocation_alias' => $validated['allocation_alias'] ?? null,
            'allocation_ports' => $ports,
        ]);

        return Response::structured([
            'node_id' => $node->id,
            'ip' => $validated['allocation_ip'],
            'alias' => $validated['allocation_alias'] ?? null,
            'ports' => $ports,
            'created' => $result['created'],
            'skipped' => $result['skipped'],
            'status' => 'created',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])->description('Node ID or UUID.')->required(),
            'allocation_ip' => $schema->string()->description('IP address or CIDR range.')->required(),
            'allocation_alias' => $schema->string()->description('Optional display alias.'),
            'allocation_ports' => $schema->array()
                ->description('Ports or ranges, for example "25565" or "25565-25570".')
                ->items($schema->string())
                ->min(1)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
