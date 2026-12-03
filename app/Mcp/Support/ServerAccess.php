<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;

class ServerAccess
{
    /**
     * Resolve a server by UUID and ensure the user can access it.
     */
    public function resolve(User $user, string $uuid): Server
    {
        $server = Server::query()
            ->with(['node', 'egg', 'allocation'])
            ->where('uuid', $uuid)
            ->first();

        if (
            is_null($server)
            || (!$user->root_admin && $user->id !== $server->owner_id
                && !$server->subusers()->where('user_id', $user->id)->exists())
        ) {
            throw new DisplayException('Server not found or you do not have access to it.');
        }

        return $server;
    }

    /**
     * Ensure the user has the given permission for the server.
     */
    public function authorize(User $user, Server $server, string $permission): void
    {
        if ($user->cannot($permission, $server)) {
            throw new DisplayException(sprintf('You do not have the [%s] permission for this server.', $permission));
        }
    }

    /**
     * Ensure the server is in a state that allows the action to run.
     */
    public function ensureAvailable(Server $server): void
    {
        try {
            $server->validateCurrentState();
        } catch (ServerStateConflictException $exception) {
            throw new DisplayException($exception->getMessage(), $exception);
        }
    }
}
