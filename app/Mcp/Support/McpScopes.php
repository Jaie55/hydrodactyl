<?php

namespace Pterodactyl\Mcp\Support;

use Laravel\Mcp\Request;
use Pterodactyl\Models\User;
use Pterodactyl\Exceptions\DisplayException;

class McpScopes
{
    /**
     * Scopes stored on the request's account API key. Keys without explicit
     * scopes are treated as having no MCP access.
     *
     * @return array<int, string>
     */
    public static function stored(Request|User|null $subject): array
    {
        $user = $subject instanceof Request ? $subject->user() : $subject;

        if (!$user instanceof User) {
            return [];
        }

        $stored = data_get($user->currentAccessToken(), 'mcp_scopes');

        return is_array($stored) ? array_values(array_filter($stored, 'is_string')) : [];
    }

    /**
     * Expand the scopes implied by the stored scope list.
     *
     * @param array<int, mixed> $scopes
     *
     * @return array<int, string>
     */
    public static function effective(array $scopes): array
    {
        $scopes = array_values(array_filter($scopes, 'is_string'));

        return match (true) {
            in_array('admin', $scopes, true) => ['read', 'write', 'destructive', 'admin'],
            in_array('destructive', $scopes, true) => ['read', 'write', 'destructive'],
            in_array('write', $scopes, true) => ['read', 'write'],
            default => in_array('read', $scopes, true) ? ['read'] : [],
        };
    }

    public static function allows(Request|User $subject, string $scope): bool
    {
        return in_array($scope, self::effective(self::stored($subject)), true);
    }

    public static function ensure(Request|User $subject, string $scope): void
    {
        if (!self::allows($subject, $scope)) {
            throw new DisplayException(__('exceptions.mcp.scope_denied', ['scope' => $scope]));
        }
    }

    public static function ensureRead(Request|User $subject): void
    {
        self::ensure($subject, 'read');
    }
}
