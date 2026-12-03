<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Pterodactyl\Services\Servers\StartupCommandService;

#[Description('Read the startup command, docker image and editable variables of a server.')]
#[IsReadOnly]
class GetServerStartupTool extends ServerTool
{
    public function __construct(ServerAccess $access, private StartupCommandService $startup)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_STARTUP_READ, true);
        $server->loadMissing(['variables', 'egg']);

        return Response::structured([
            'uuid' => $server->uuid,
            'startup_command' => $this->startup->handle($server),
            'raw_startup_command' => $server->startup,
            'docker_image' => $server->image,
            'docker_images' => $server->egg->docker_images,
            'variables' => $server->variables
                ->where('user_viewable', true)
                ->map(fn (EggVariable $variable) => [
                    'name' => $variable->name,
                    'description' => $variable->description,
                    'env_variable' => $variable->env_variable,
                    'default_value' => $variable->default_value,
                    'server_value' => $variable->server_value,
                    'is_editable' => $variable->user_editable,
                    'rules' => $variable->rules,
                ])->values()->all(),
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
            'startup_command' => $schema->string(),
            'raw_startup_command' => $schema->string(),
            'docker_image' => $schema->string(),
            'docker_images' => $schema->object(),
            'variables' => $schema->array()->items($schema->object([
                'name' => $schema->string(),
                'description' => $schema->string()->nullable(),
                'env_variable' => $schema->string(),
                'default_value' => $schema->string()->nullable(),
                'server_value' => $schema->string()->nullable(),
                'is_editable' => $schema->boolean(),
                'rules' => $schema->string(),
            ])),
        ];
    }
}
