<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Show the authenticated account, its MCP scopes, whether the key is MCP-only, and the servers it can access.')]
#[IsReadOnly]
class GetAccountTool extends ServerTool
{
    public function __construct(ServerAccess $access)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $stored = data_get($user->currentAccessToken(), 'mcp_scopes');
        $scopes = is_array($stored) ? array_values(array_filter($stored, 'is_string')) : null;
        $effective = $this->effectiveScopes($scopes ?? []);

        if (!$user->root_admin) {
            $effective = array_values(array_diff($effective, ['admin']));
        }

        $owned = $user->servers()->count();
        $subuser = Subuser::query()->where('user_id', $user->id)->count();
        $accessible = Server::query()
            ->whereIn('servers.id', $user->accessibleServers()->select('servers.id'))
            ->count();

        return Response::structured([
            'user' => [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'username' => $user->username,
                'email' => $user->email,
            ],
            'role' => match (true) {
                $user->root_admin => 'panel_admin',
                $owned > 0 => 'server_owner',
                $subuser > 0 => 'server_subuser',
                default => 'user',
            },
            'root_admin' => (bool) $user->root_admin,
            'mcp_scopes' => $scopes,
            'mcp_only' => (bool) data_get($user->currentAccessToken(), 'mcp_only', false),
            'effective_scopes' => $effective,
            'can_use_panel_admin_tools' => $user->root_admin && in_array('admin', $effective, true),
            'servers' => [
                'owned' => $owned,
                'subuser' => $subuser,
                'accessible' => $accessible,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
