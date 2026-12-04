<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Mount;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the mounts configured on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListMountsTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $mounts = Mount::query()
            ->withCount(['eggs', 'nodes', 'servers'])
            ->orderBy('name')
            ->get();

        return Response::structured([
            'mounts' => $mounts->map(fn (Mount $mount) => AdminPresenter::mount($mount))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
