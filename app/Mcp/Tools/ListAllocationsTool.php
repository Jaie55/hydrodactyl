<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Permission;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the network allocations assigned to a server.')]
#[IsReadOnly]
class ListAllocationsTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_ALLOCATION_READ, true);
        $server->loadMissing('allocations');

        return Response::structured([
            'uuid' => $server->uuid,
            'allocations' => $server->allocations->map(fn (Allocation $allocation) => [
                'id' => $allocation->id,
                'ip' => $allocation->ip,
                'ip_alias' => $allocation->ip_alias,
                'port' => $allocation->port,
                'notes' => $allocation->notes,
                'is_primary' => $allocation->id === $server->allocation_id,
            ])->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'allocations' => $schema->array()->items($schema->object([
                'id' => $schema->integer(),
                'ip' => $schema->string(),
                'ip_alias' => $schema->string()->nullable(),
                'port' => $schema->integer(),
                'notes' => $schema->string()->nullable(),
                'is_primary' => $schema->boolean(),
            ])),
        ];
    }
}
