<?php

namespace Pterodactyl\Mcp\Resources;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Laravel\Mcp\Server\Resource;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Attributes\MimeType;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Every game server the authenticated account can access.')]
#[Uri('hydrodactyl://servers')]
#[MimeType('application/json')]
class ServersResource extends Resource
{
    use RequiresReadScope;

    protected string $name = 'servers';

    protected string $title = 'Servers';

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw ValidationException::withMessages(['auth' => __('exceptions.mcp.account_required')]);
        }

        $this->ensureReadScope($user);

        $servers = Server::query()
            ->with(['node', 'egg', 'allocation'])
            ->whereIn('servers.id', $user->accessibleServers()->select('servers.id'))
            ->orderBy('servers.name')
            ->get();

        return Response::json([
            'total' => $servers->count(),
            'servers' => $servers->map(fn (Server $server) => [
                'uuid' => $server->uuid,
                'uuid_short' => $server->uuidShort,
                'name' => $server->name,
                'description' => $server->description,
                'status' => $server->status,
                'is_suspended' => $server->isSuspended(),
                'node' => $server->node->name,
                'daemon_type' => $server->node->daemonType,
                'egg' => $server->egg->name,
                'limits' => [
                    'memory' => (int) $server->memory,
                    'disk' => (int) $server->disk,
                    'cpu' => (int) $server->cpu,
                ],
            ])->values()->all(),
        ]);
    }
}
