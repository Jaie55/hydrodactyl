<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\DatabaseHost;

class AdminPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'uuid' => $user->uuid,
            'username' => $user->username,
            'email' => $user->email,
            'name_first' => $user->name_first,
            'name_last' => $user->name_last,
            'root_admin' => (bool) $user->root_admin,
            'use_totp' => (bool) $user->use_totp,
            'language' => $user->language,
            'created_at' => $user->created_at?->toAtomString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function node(Node $node): array
    {
        $node->loadMissing('location');

        return [
            'id' => $node->id,
            'uuid' => $node->uuid,
            'name' => $node->name,
            'description' => $node->description,
            'location' => [
                'id' => $node->location->id,
                'short' => $node->location->short,
                'long' => $node->location->long,
            ],
            'fqdn' => $node->fqdn,
            'internal_fqdn' => $node->internal_fqdn,
            'scheme' => $node->scheme,
            'behind_proxy' => (bool) $node->behind_proxy,
            'public' => (bool) $node->public,
            'maintenance_mode' => (bool) $node->maintenance_mode,
            'daemon_type' => $node->daemonType,
            'daemon_listen' => (int) $node->daemonListen,
            'daemon_sftp' => (int) $node->daemonSFTP,
            'daemon_base' => $node->daemonBase,
            'memory' => (int) $node->memory,
            'memory_overallocate' => (int) $node->memory_overallocate,
            'disk' => (int) $node->disk,
            'disk_overallocate' => (int) $node->disk_overallocate,
            'upload_size' => (int) $node->upload_size,
            'servers_count' => (int) ($node->servers_count ?? $node->servers()->count()),
            'created_at' => $node->created_at->toAtomString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function allocation(Allocation $allocation, bool $withServer = false): array
    {
        $data = [
            'id' => $allocation->id,
            'ip' => $allocation->ip,
            'ip_alias' => $allocation->ip_alias,
            'port' => (int) $allocation->port,
            'server_id' => $allocation->server_id,
        ];

        if ($withServer) {
            $allocation->loadMissing('server:id,name');
            $data['server'] = $allocation->server ? [
                'id' => $allocation->server->id,
                'name' => $allocation->server->name,
            ] : null;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function mount(Mount $mount, bool $withRelations = false): array
    {
        $data = [
            'id' => $mount->id,
            'uuid' => $mount->uuid,
            'name' => $mount->name,
            'description' => $mount->description,
            'source' => $mount->source,
            'target' => $mount->target,
            'read_only' => (bool) $mount->read_only,
            'user_mountable' => (bool) $mount->user_mountable,
            'eggs_count' => (int) ($mount->eggs_count ?? $mount->eggs()->count()),
            'nodes_count' => (int) ($mount->nodes_count ?? $mount->nodes()->count()),
            'servers_count' => (int) ($mount->servers_count ?? $mount->servers()->count()),
        ];

        if ($withRelations) {
            $mount->loadMissing(['eggs:id,name', 'nodes:id,name,fqdn']);
            $data['eggs'] = $mount->eggs->map(fn (Egg $egg) => [
                'id' => $egg->id,
                'name' => $egg->name,
            ])->values()->all();
            $data['nodes'] = $mount->nodes->map(fn (Node $node) => [
                'id' => $node->id,
                'name' => $node->name,
                'fqdn' => $node->fqdn,
            ])->values()->all();
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function databaseHost(DatabaseHost $host): array
    {
        $host->loadMissing('node');

        return [
            'id' => $host->id,
            'name' => $host->name,
            'host' => $host->host,
            'port' => (int) $host->port,
            'username' => $host->username,
            'node_id' => $host->node_id,
            'node' => $host->node ? [
                'id' => $host->node->id,
                'name' => $host->node->name,
            ] : null,
            'max_databases' => $host->max_databases,
            'databases_count' => (int) ($host->databases_count ?? $host->databases()->count()),
            'created_at' => $host->created_at->toAtomString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function location(Location $location): array
    {
        return [
            'id' => $location->id,
            'short' => $location->short,
            'long' => $location->long,
            'region' => $location->region(),
            'nodes_count' => isset($location->nodes_count) ? (int) $location->nodes_count : null,
            'servers_count' => isset($location->servers_count) ? (int) $location->servers_count : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function nest(Nest $nest): array
    {
        return [
            'id' => $nest->id,
            'uuid' => $nest->uuid,
            'author' => $nest->author,
            'name' => $nest->name,
            'description' => $nest->description,
            'eggs_count' => (int) ($nest->eggs_count ?? $nest->eggs()->count()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function egg(Egg $egg, bool $withVariables = false): array
    {
        $data = [
            'id' => $egg->id,
            'uuid' => $egg->uuid,
            'nest_id' => $egg->nest_id,
            'author' => $egg->author,
            'name' => $egg->name,
            'description' => $egg->description,
            'startup' => $egg->startup,
            'docker_images' => $egg->docker_images,
            'features' => $egg->features,
            'file_denylist' => $egg->file_denylist,
            'force_outgoing_ip' => (bool) $egg->force_outgoing_ip,
            'config_from' => $egg->config_from,
            'config_stop' => $egg->config_stop,
            'config_startup' => $egg->config_startup,
            'config_logs' => $egg->config_logs,
            'config_files' => $egg->config_files,
            'servers_count' => (int) ($egg->servers_count ?? $egg->servers()->count()),
        ];

        if ($withVariables) {
            $egg->loadMissing('variables');
            $data['variables'] = $egg->variables
                ->map(fn ($variable) => [
                    'id' => $variable->id,
                    'name' => $variable->name,
                    'env_variable' => $variable->env_variable,
                    'default_value' => $variable->default_value,
                    'user_viewable' => (bool) $variable->user_viewable,
                    'user_editable' => (bool) $variable->user_editable,
                    'rules' => $variable->rules,
                    'description' => $variable->description,
                ])
                ->values()
                ->all();
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function server(Server $server): array
    {
        $server->loadMissing(['node', 'user', 'nest', 'egg', 'allocation']);

        return [
            'id' => $server->id,
            'uuid' => $server->uuid,
            'uuid_short' => $server->uuidShort,
            'name' => $server->name,
            'description' => $server->description,
            'external_id' => $server->external_id,
            'status' => $server->status,
            'is_installed' => $server->isInstalled(),
            'is_suspended' => $server->isSuspended(),
            'owner' => [
                'id' => $server->user->id,
                'username' => $server->user->username,
                'email' => $server->user->email,
            ],
            'node' => [
                'id' => $server->node->id,
                'name' => $server->node->name,
                'daemon_type' => $server->node->daemonType,
            ],
            'nest' => [
                'id' => $server->nest->id,
                'name' => $server->nest->name,
            ],
            'egg' => [
                'id' => $server->egg->id,
                'name' => $server->egg->name,
            ],
            'allocation' => [
                'id' => $server->allocation->id,
                'ip' => $server->allocation->ip,
                'port' => $server->allocation->port,
            ],
            'limits' => [
                'memory' => (int) $server->memory,
                'disk' => (int) $server->disk,
                'cpu' => (int) $server->cpu,
                'swap' => (int) $server->swap,
                'io' => (int) $server->io,
            ],
            'created_at' => $server->created_at?->toAtomString(),
        ];
    }
}
