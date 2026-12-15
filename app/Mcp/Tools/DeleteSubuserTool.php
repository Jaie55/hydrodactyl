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
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

#[Description('Remove a user access from a server.')]
#[IsDestructive]
class DeleteSubuserTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_USER_DELETE, true);
        $subuser = $this->access->subuser($server, (int) $request->get('subuser_id'));

        if (
            $subuser->user_id === $user->id
            && !$user->root_admin
            && $user->id !== $server->owner_id
        ) {
            throw new DisplayException(__('exceptions.subusers.editing_self'));
        }

        $subuser->loadMissing('user');
        $email = $subuser->user->email;

        if ($this->dryRun($request)) {
            $preview = [
                'uuid' => $server->uuid,
                'subuser_id' => $subuser->id,
                'status' => 'would_delete',
            ];

            if ($user->can(Permission::ACTION_USER_READ, $server)) {
                $preview['email'] = $email;
            }

            return $this->dryRunResponse($preview);
        }

        $subuser->delete();

        $revoked = true;

        try {
            $this->daemon->server($server)->setServer($server)->revokeUserJTI($subuser->user_id);
        } catch (DaemonConnectionException $exception) {
            Log::warning($exception, ['user_id' => $subuser->user_id, 'server_id' => $server->id]);
            $revoked = false;
        }

        Activity::event('server:subuser.delete')
            ->subject($server, $subuser->user)
            ->property(['email' => $email, 'revoked' => $revoked])
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'subuser_id' => $subuser->id,
            'status' => 'deleted',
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
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
