<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Allocations\FindAssignableAllocationService;

#[Description('Assign a new network allocation to a server.')]
class CreateAllocationTool extends ServerTool
{
    public function __construct(ServerAccess $access, private FindAssignableAllocationService $allocations)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_ALLOCATION_CREATE, true);

        if ($server->allocations()->count() >= $server->allocation_limit && $server->allocation_limit != null) {
            throw new DisplayException(__('exceptions.client.network.allocation_limit'));
        }

        $allocation = $this->allocations->handle($server);

        Activity::event('server:allocation.create')
            ->subject($server, $allocation)
            ->property('allocation', $allocation->toString())
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'allocation' => [
                'id' => $allocation->id,
                'ip' => $allocation->ip,
                'ip_alias' => $allocation->ip_alias,
                'port' => $allocation->port,
                'notes' => $allocation->notes,
                'is_primary' => $allocation->id === $server->allocation_id,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
