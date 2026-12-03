<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;

abstract class ServerTool extends Tool
{
    public function __construct(protected ServerAccess $access)
    {
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        try {
            return $this->execute($request);
        } catch (DisplayException $exception) {
            return Response::error($exception->getMessage());
        }
    }

    abstract protected function execute(Request $request): Response|ResponseFactory;

    protected function user(Request $request): User
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw new DisplayException('This tool requires an authenticated account.');
        }

        return $user;
    }

    protected function server(Request $request, ?string $permission = null, bool $requireAvailable = false): Server
    {
        $user = $this->user($request);
        $server = $this->access->resolve($user, (string) $request->get('server'));

        if (!is_null($permission)) {
            $this->access->authorize($user, $server, $permission);
        }

        if ($requireAvailable) {
            $this->access->ensureAvailable($server);
        }

        return $server;
    }
}
