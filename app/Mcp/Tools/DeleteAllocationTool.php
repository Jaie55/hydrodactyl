<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Permission;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Remove an allocation from a server.')]
#[IsDestructive]
class DeleteAllocationTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_ALLOCATION_DELETE, true);
        $allocation = $this->access->allocation($server, (int) $request->get('allocation_id'));

        if (!$server->allowsAllocations()) {
            throw new DisplayException(__('exceptions.client.network.no_allocation_limit'));
        }

        if ($allocation->id === $server->allocation_id) {
            throw new DisplayException(__('exceptions.client.network.primary_allocation'));
        }

        $address = $allocation->toString();
        $id = $allocation->id;

        if ($this->dryRun($request)) {
            $preview = [
                'uuid' => $server->uuid,
                'allocation_id' => $id,
                'status' => 'would_delete',
            ];

            if ($user->can(Permission::ACTION_ALLOCATION_READ, $server)) {
                $preview['allocation'] = $address;
            }

            return $this->dryRunResponse($preview);
        }

        Allocation::query()->whereKey($id)->update([
            'notes' => null,
            'server_id' => null,
        ]);

        Activity::event('server:allocation.delete')
            ->subject($server, $allocation)
            ->property('allocation', $address)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'allocation_id' => $id,
            'status' => 'deleted',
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
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
