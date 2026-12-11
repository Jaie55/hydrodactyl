<?php

namespace Pterodactyl\Mcp\Resources;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Support\UriTemplate;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Contracts\Completable;
use Pterodactyl\Mcp\Support\CompletesServers;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;

#[Description('A single game server, addressed by UUID.')]
#[MimeType('application/json')]
class ServerResource extends Resource implements HasUriTemplate, Completable
{
    use CompletesServers;
    use RequiresReadScope;

    protected string $name = 'server';

    protected string $title = 'Server';

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('hydrodactyl://servers/{server}');
    }

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw ValidationException::withMessages(['auth' => __('exceptions.mcp.account_required')]);
        }

        $this->ensureReadScope($user);

        $server = Server::query()
            ->with(['node', 'egg', 'allocation'])
            ->where('uuid', (string) $request->get('server'))
            ->first();

        if (
            is_null($server)
            || (!$user->root_admin && $user->id !== $server->owner_id
                && !$server->subusers()->where('user_id', $user->id)->exists())
        ) {
            throw ValidationException::withMessages(['uri' => __('exceptions.mcp.server_not_found')]);
        }

        return Response::json([
            'uuid' => $server->uuid,
            'uuid_short' => $server->uuidShort,
            'name' => $server->name,
            'description' => $server->description,
            'status' => $server->status,
            'is_installed' => $server->isInstalled(),
            'is_suspended' => $server->isSuspended(),
            'node' => [
                'name' => $server->node->name,
                'daemon_type' => $server->node->daemonType,
                'fqdn' => $server->node->fqdn,
            ],
            'nest' => $server->nest->name,
            'egg' => $server->egg->name,
            'allocation' => [
                'ip' => $server->allocation->ip,
                'port' => $server->allocation->port,
            ],
            'limits' => [
                'memory' => (int) $server->memory,
                'swap' => (int) $server->swap,
                'disk' => (int) $server->disk,
                'cpu' => (int) $server->cpu,
                'io' => (int) $server->io,
                'database_limit' => (int) $server->database_limit,
                'allocation_limit' => (int) $server->allocation_limit,
                'backup_limit' => (int) $server->backup_limit,
            ],
            'created_at' => $server->created_at?->toAtomString(),
        ]);
    }
}
