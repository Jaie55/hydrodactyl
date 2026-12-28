<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Mcp\Support\SubuserPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Mcp\Support\SubuserPermissions;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Repositories\Eloquent\SubuserRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

#[Description('Replace the permissions granted to a server subuser.')]
#[IsDestructive]
class UpdateSubuserTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private SubuserRepository $subusers,
        private DaemonGateway $daemon,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_USER_UPDATE, true);
        $subuser = $this->access->subuser($server, (int) $request->get('subuser_id'));

        $subuser->loadMissing('user');

        if ($subuser->user_id === $user->id) {
            throw new DisplayException(__('exceptions.subusers.editing_self'));
        }

        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string'],
        ]);
        $requested = $validated['permissions'];
        SubuserPermissions::ensureAssignable($user, $server, $requested);
        $permissions = SubuserPermissions::clean($requested);

        foreach ($permissions as $permission) {
            $this->recordPermissionCheck($server, $permission);
        }

        $current = $subuser->permissions;

        sort($permissions);
        sort($current);

        if ($permissions !== $current) {
            $this->subusers->update($subuser->id, ['permissions' => $permissions]);

            $revoked = true;

            try {
                $this->daemon->server($server)->setServer($server)->revokeUserJTI($subuser->user_id);
            } catch (DaemonConnectionException $exception) {
                Log::warning($exception, ['user_id' => $subuser->user_id, 'server_id' => $server->id]);
                $revoked = false;
            }

            Activity::event('server:subuser.update')
                ->subject($server, $subuser->user)
                ->property([
                    'email' => $subuser->user->email,
                    'old' => $current,
                    'new' => $permissions,
                    'revoked' => $revoked,
                ])
                ->log();

            $subuser->refresh();
        }

        return Response::structured([
            'uuid' => $server->uuid,
            'subuser' => SubuserPresenter::present($subuser),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'subuser_id' => $schema->integer()
                ->description('The subuser ID, as returned by list-subusers.')
                ->required(),
            'permissions' => $schema->array()
                ->description('The full permission set to apply.')
                ->items($schema->string())
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
