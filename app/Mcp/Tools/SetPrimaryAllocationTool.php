<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Repositories\Eloquent\ServerRepository;

#[Description('Set the primary allocation used by a server.')]
#[IsDestructive]
class SetPrimaryAllocationTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ServerRepository $servers)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_ALLOCATION_UPDATE, true);
        $allocation = $this->access->allocation($server, (int) $request->get('allocation_id'));

        $this->servers->update($server->id, ['allocation_id' => $allocation->id]);

        Activity::event('server:allocation.primary')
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
                'is_primary' => true,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'allocation_id' => $schema->integer()
                ->description('The allocation ID, as returned by list-allocations.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
