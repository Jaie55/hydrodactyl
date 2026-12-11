<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Laravel\Mcp\Server\Completions\CompletionResponse;

trait CompletesServers
{
    /**
     * @param array<string, mixed> $context
     */
    public function complete(string $argument, string $value, array $context): CompletionResponse
    {
        if ($argument !== 'server') {
            return CompletionResponse::empty();
        }

        $user = request()->user() ?? auth()->user();

        if (!$user instanceof User || !McpScopes::allows($user, 'read')) {
            return CompletionResponse::empty();
        }

        $servers = Server::query()
            ->whereIn('servers.id', $user->accessibleServers()->select('servers.id'))
            ->orderBy('name')
            ->pluck('uuid')
            ->all();

        return CompletionResponse::match($servers);
    }
}
