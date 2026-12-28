<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Users\UserDeletionService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete a user account. Requires a root administrator.')]
#[IsDestructive]
class DeleteUserTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private UserDeletionService $users,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $admin = $this->admin($request);
        $user = $this->findUser($request->get('user'));

        if ($admin->id === $user->id) {
            throw new DisplayException(__('exceptions.mcp.cannot_delete_self'));
        }

        if ($this->dryRun($request)) {
            if ($user->servers()->exists()) {
                throw new DisplayException(__('admin.user.exceptions.user_has_servers'));
            }

            return $this->dryRunResponse([
                'user_id' => $user->id,
                'status' => 'would_delete',
            ]);
        }

        $this->users->handle($user);

        return Response::structured([
            'user_id' => $user->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->union(['string', 'integer'])
                ->description('User ID, UUID or email address.')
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
