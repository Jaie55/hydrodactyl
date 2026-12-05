<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get an egg with its variables. Requires a root administrator.')]
#[IsReadOnly]
class GetEggTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $egg = $this->findEgg($request->get('egg'));

        $egg->loadCount('servers');

        return Response::structured([
            'egg' => AdminPresenter::egg($egg, true),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'egg' => $schema->union(['string', 'integer'])
                ->description('Egg ID or UUID.')
                ->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'egg' => $schema->object([
                'id' => $schema->integer(),
                'uuid' => $schema->string(),
                'nest_id' => $schema->integer(),
                'author' => $schema->string(),
                'name' => $schema->string(),
                'description' => $schema->string()->nullable(),
                'startup' => $schema->string()->nullable(),
                'docker_images' => $schema->object(),
                'features' => $schema->array()->nullable(),
                'file_denylist' => $schema->array()->nullable(),
                'force_outgoing_ip' => $schema->boolean(),
                'config_from' => $schema->integer()->nullable(),
                'config_stop' => $schema->string()->nullable(),
                'config_startup' => $schema->string()->nullable(),
                'config_logs' => $schema->string()->nullable(),
                'config_files' => $schema->string()->nullable(),
                'servers_count' => $schema->integer(),
                'variables' => $schema->array()->items($schema->object()),
            ]),
        ];
    }
}
