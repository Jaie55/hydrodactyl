<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Permission;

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
}
