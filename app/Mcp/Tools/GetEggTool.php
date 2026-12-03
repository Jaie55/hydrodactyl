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
            'egg' => $schema->string()
                ->description('Egg ID or UUID.')
                ->required(),
        ];
    }
}
