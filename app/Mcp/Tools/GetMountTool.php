<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get a mount with its eggs and nodes. Requires a root administrator.')]
#[IsReadOnly]
class GetMountTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $mount = $this->findMount($request->get('mount'));

        return Response::structured([
            'mount' => AdminPresenter::mount($mount, true),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mount' => $schema->union(['string', 'integer'])->description('Mount ID or UUID.')->required(),
        ];
    }
}
