<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Subuser;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\SubuserPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the subusers that have access to a server.')]
#[IsReadOnly]
class ListSubusersTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_USER_READ, true);

        return Response::structured([
            'uuid' => $server->uuid,
            'subusers' => $server->subusers()->with('user')->get()
                ->map(fn (Subuser $subuser) => SubuserPresenter::present($subuser))
                ->values()
                ->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'subusers' => $schema->array()->items($schema->object([
                'id' => $schema->integer(),
                'user_id' => $schema->integer(),
                'email' => $schema->string(),
                'username' => $schema->string(),
                'name' => $schema->string(),
                'permissions' => $schema->array()->items($schema->string()),
                'created_at' => $schema->string(),
            ])),
        ];
    }
}
