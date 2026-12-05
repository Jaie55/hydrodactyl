<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Illuminate\Support\Arr;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Backup;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Pterodactyl\Services\Servers\GetUserPermissionsService;

#[Description('Get a compact summary of a server: configuration, permissions, live resources, backups, schedules and recent activity.')]
#[IsReadOnly]
class GetServerContextTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private DaemonGateway $daemon,
        private GetUserPermissionsService $permissions,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request);
        $server->loadMissing(['node', 'egg', 'allocation', 'allocations']);

        $canReadBackups = $user->can(Permission::ACTION_BACKUP_READ, $server);
        $canReadSchedules = $user->can(Permission::ACTION_SCHEDULE_READ, $server);
        $canReadActivity = $user->can(Permission::ACTION_ACTIVITY_READ, $server);
        $canReadDatabases = $user->can(Permission::ACTION_DATABASE_READ, $server);
        $canReadSubusers = $user->can(Permission::ACTION_USER_READ, $server);
        $canReadAllocations = $user->can(Permission::ACTION_ALLOCATION_READ, $server);

        $resources = null;

        try {
            $details = $this->daemon->server($server)->setServer($server)->getDetails();
            $resources = [
                'state' => Arr::get($details, 'state', 'stopped'),
                'memory_bytes' => Arr::get($details, 'utilization.memory_bytes', 0),
                'cpu_absolute' => Arr::get($details, 'utilization.cpu_absolute', 0),
                'disk_bytes' => Arr::get($details, 'utilization.disk_bytes', 0),
                'network_rx_bytes' => Arr::get($details, 'utilization.network.rx_bytes', 0),
                'network_tx_bytes' => Arr::get($details, 'utilization.network.tx_bytes', 0),
                'uptime' => Arr::get($details, 'utilization.uptime', 0),
            ];
        } catch (\Throwable) {
            // The daemon may be offline; the rest of the context is still useful.
        }

        $backups = [];

        if ($canReadBackups) {
            $backups = $server->backups()
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
                ->map(fn (Backup $backup) => [
                    'uuid' => $backup->uuid,
                    'name' => $backup->name,
                    'bytes' => $backup->bytes,
                    'is_successful' => $backup->is_successful,
                    'is_locked' => $backup->is_locked,
                    'created_at' => $backup->created_at->toAtomString(),
                ])
                ->values()
                ->all();
        }

        $schedules = [];

        if ($canReadSchedules) {
            $schedules = $server->schedules()
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->map(fn (Schedule $schedule) => [
                    'id' => $schedule->id,
                    'name' => $schedule->name,
                    'is_active' => $schedule->is_active,
                    'last_run_at' => $schedule->last_run_at?->toAtomString(),
                    'next_run_at' => $schedule->next_run_at?->toAtomString(),
                    'tasks' => $schedule->tasks()->count(),
                ])
                ->values()
                ->all();
        }

        $activity = [];

        if ($canReadActivity) {
            $activity = $server->activity()
                ->whereNotIn('activity_logs.event', ActivityLog::DISABLED_EVENTS)
                ->with('actor')
                ->orderByDesc('timestamp')
                ->limit(5)
                ->get()
                ->map(fn (ActivityLog $log) => [
                    'event' => $log->event,
                    'description' => $log->description,
                    'timestamp' => $log->timestamp->toAtomString(),
                    'actor' => $log->actor instanceof User ? $log->actor->username : null,
                ])
                ->values()
                ->all();
        }

        return Response::structured([
            'server' => [
                'uuid' => $server->uuid,
                'name' => $server->name,
                'status' => $server->status,
                'is_suspended' => $server->isSuspended(),
                'is_owner' => $user->id === $server->owner_id,
                'node' => $server->node->name,
                'egg' => $server->egg->name,
                'allocation' => [
                    'ip' => $server->allocation?->ip,
                    'port' => $server->allocation?->port,
                ],
                'limits' => [
                    'memory' => $server->memory,
                    'disk' => $server->disk,
                    'cpu' => $server->cpu,
                ],
            ],
            'permissions' => $this->permissions->handle($server, $user),
            'resources' => $resources,
            'resources_available' => $resources !== null,
            'counts' => [
                'backups' => $canReadBackups ? $server->backups()->count() : null,
                'schedules' => $canReadSchedules ? $server->schedules()->count() : null,
                'databases' => $canReadDatabases ? $server->databases()->count() : null,
                'allocations' => $canReadAllocations ? $server->allocations->count() : null,
                'subusers' => $canReadSubusers ? $server->subusers()->count() : null,
            ],
            'backups' => $backups,
            'schedules' => $schedules,
            'activity' => $activity,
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
            'server' => $schema->object([
                'uuid' => $schema->string(),
                'name' => $schema->string(),
                'status' => $schema->string()->nullable(),
                'is_suspended' => $schema->boolean(),
                'is_owner' => $schema->boolean(),
                'node' => $schema->string(),
                'egg' => $schema->string(),
                'allocation' => $schema->object([
                    'ip' => $schema->string()->nullable(),
                    'port' => $schema->integer()->nullable(),
                ]),
                'limits' => $schema->object([
                    'memory' => $schema->integer(),
                    'disk' => $schema->integer(),
                    'cpu' => $schema->integer(),
                ]),
            ]),
            'permissions' => $schema->array()->items($schema->string()),
            'resources' => $schema->object([
                'state' => $schema->string(),
                'memory_bytes' => $schema->integer(),
                'cpu_absolute' => $schema->number(),
                'disk_bytes' => $schema->integer(),
                'network_rx_bytes' => $schema->integer(),
                'network_tx_bytes' => $schema->integer(),
                'uptime' => $schema->integer(),
            ])->nullable(),
            'resources_available' => $schema->boolean(),
            'counts' => $schema->object([
                'backups' => $schema->integer()->nullable(),
                'schedules' => $schema->integer()->nullable(),
                'databases' => $schema->integer()->nullable(),
                'allocations' => $schema->integer()->nullable(),
                'subusers' => $schema->integer()->nullable(),
            ]),
            'backups' => $schema->array()->items($schema->object([
                'uuid' => $schema->string(),
                'name' => $schema->string(),
                'bytes' => $schema->integer(),
                'is_successful' => $schema->boolean(),
                'is_locked' => $schema->boolean(),
                'created_at' => $schema->string()->nullable(),
            ])),
            'schedules' => $schema->array()->items($schema->object([
                'id' => $schema->integer(),
                'name' => $schema->string(),
                'is_active' => $schema->boolean(),
                'last_run_at' => $schema->string()->nullable(),
                'next_run_at' => $schema->string()->nullable(),
                'tasks' => $schema->integer(),
            ])),
            'activity' => $schema->array()->items($schema->object([
                'event' => $schema->string(),
                'description' => $schema->string()->nullable(),
                'timestamp' => $schema->string(),
                'actor' => $schema->string()->nullable(),
            ])),
        ];
    }
}
