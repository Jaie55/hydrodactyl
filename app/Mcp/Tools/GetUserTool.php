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
            'user' => $schema->union(['string', 'integer'])
                ->description('User ID, UUID or email address.')
                ->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->object([
                'id' => $schema->integer(),
                'uuid' => $schema->string(),
                'username' => $schema->string(),
                'email' => $schema->string(),
                'name_first' => $schema->string(),
                'name_last' => $schema->string()->nullable(),
                'root_admin' => $schema->boolean(),
                'use_totp' => $schema->boolean(),
                'language' => $schema->string(),
                'created_at' => $schema->string()->nullable(),
                'servers_count' => $schema->integer(),
                'subuser_of_count' => $schema->integer(),
            ]),
        ];
    }
}
