<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Update the notes attached to a server allocation.')]
class UpdateAllocationTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_ALLOCATION_UPDATE, true);
        $allocation = $this->access->allocation($server, (int) $request->get('allocation_id'));

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $original = $allocation->notes;
        $allocation->forceFill(['notes' => $validated['notes'] ?? null])->save();

        if ($original !== $allocation->notes) {
            Activity::event('server:allocation.notes')
                ->subject($server, $allocation)
                ->property(['allocation' => $allocation->toString(), 'old' => $original, 'new' => $allocation->notes])
                ->log();
        }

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
            'allocation_id' => $schema->integer()
                ->description('The allocation ID, as returned by list-allocations.')
                ->required(),
            'notes' => $schema->string()
                ->description('The new notes for the allocation. Omit or pass null to clear them.')
                ->nullable(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
