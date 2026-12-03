<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Subuser;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get a user by ID, UUID or email. Requires a root administrator.')]
#[IsReadOnly]
class GetUserTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $user = $this->findUser($request->get('user'));
        $user->loadCount('servers');

        return Response::structured([
            'user' => AdminPresenter::user($user) + [
                'servers_count' => (int) $user->servers_count,
                'subuser_of_count' => Subuser::query()->where('user_id', $user->id)->count(),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->string()
                ->description('User ID, UUID or email address.')
                ->required(),
        ];
    }
}
