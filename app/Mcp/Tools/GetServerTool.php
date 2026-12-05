<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Pterodactyl\Services\Servers\StartupCommandService;
use Pterodactyl\Services\Servers\GetUserPermissionsService;

#[Description('Get the configuration, limits and permissions for a single server.')]
#[IsReadOnly]
class GetServerTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private StartupCommandService $startup,
        private GetUserPermissionsService $permissions,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request);
        $server->loadMissing(['variables', 'allocations']);

        $canReadAllocations = $user->can(Permission::ACTION_ALLOCATION_READ, $server);

        return Response::structured([
            'uuid' => $server->uuid,
            'uuid_short' => $server->uuidShort,
            'name' => $server->name,
            'description' => $server->description,
            'status' => $server->status,
            'is_suspended' => $server->isSuspended(),
            'is_owner' => $user->id === $server->owner_id,
            'permissions' => $this->permissions->handle($server, $user),
            'node' => [
                'name' => $server->node->name,
                'daemon_type' => $server->node->daemonType,
                'maintenance' => $server->node->isUnderMaintenance(),
            ],
            'egg' => [
                'uuid' => $server->egg->uuid,
                'name' => $server->egg->name,
            ],
            'allocation' => [
                'ip' => $server->allocation?->ip,
                'port' => $server->allocation?->port,
            ],
            'allocations' => $canReadAllocations
                ? $server->allocations->map(fn ($allocation) => [
                    'id' => $allocation->id,
                    'ip' => $allocation->ip,
                    'port' => $allocation->port,
                    'is_primary' => $allocation->id === $server->allocation_id,
                ])->values()->all()
                : [],
            'limits' => [
                'memory' => $server->memory,
                'swap' => $server->swap,
                'disk' => $server->disk,
                'io' => $server->io,
                'cpu' => $server->cpu,
                'threads' => $server->threads,
                'oom_disabled' => $server->oom_disabled,
            ],
            'feature_limits' => [
                'databases' => $server->database_limit,
                'allocations' => $server->allocation_limit,
                'backups' => $server->backup_limit,
            ],
            'docker_image' => $server->image,
            'startup_command' => $this->startup->handle(
                $server,
                !$user->can(Permission::ACTION_STARTUP_READ, $server)
            ),
            'created_at' => $server->created_at?->toAtomString(),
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
}
