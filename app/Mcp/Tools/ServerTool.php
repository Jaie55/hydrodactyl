<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Validation\ValidationException;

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
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            return Response::error(is_string($message) ? $message : $exception->getMessage());
        }
    }

    abstract protected function execute(Request $request): Response|ResponseFactory;

    protected function user(Request $request): User
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw new DisplayException(__('exceptions.mcp.account_required'));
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

    protected function authorizeAction(User $user, Server $server, string $action, ?string $payload = null): void
    {
        $permission = Task::permissionForAction($action, $payload);

        if (!is_null($permission) && $user->cannot($permission, $server)) {
            throw new DisplayException(__('exceptions.mcp.permission_denied', ['permission' => $permission]));
        }
    }
}
