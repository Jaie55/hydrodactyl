<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Permission;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Servers\GetUserPermissionsService;

class SubuserPermissions
{
    /**
     * Every permission key that can be assigned to a subuser.
     *
     * @return string[]
     */
    public static function allowed(): array
    {
        return Permission::permissions()
            ->map(fn ($group, $prefix) => array_map(
                fn ($key) => "{$prefix}.{$key}",
                array_keys($group['keys'])
            ))
            ->flatten()
            ->all();
    }

    /**
     * Drop unknown permissions and always keep websocket access.
     *
     * @param array<int, string> $permissions
     *
     * @return string[]
     */
    public static function clean(array $permissions): array
    {
        $cleaned = array_values(array_intersect($permissions, self::allowed()));
        $cleaned[] = Permission::ACTION_WEBSOCKET_CONNECT;

        return array_values(array_unique($cleaned));
    }

    /**
     * Prevent a subuser from granting permissions they do not hold themselves.
     * Mirrors the panel's SubuserRequest authorization.
     *
     * @param array<int, mixed> $permissions
     */
    public static function ensureAssignable(User $actor, Server $server, array $permissions): void
    {
        if ($actor->root_admin || $actor->id === $server->owner_id) {
            return;
        }

        $allowed = app(GetUserPermissionsService::class)->handle($server, $actor);

        if (count(array_diff($permissions, $allowed)) > 0) {
            throw new DisplayException(__('exceptions.subusers.permissions_exceeded'));
        }
    }
}
