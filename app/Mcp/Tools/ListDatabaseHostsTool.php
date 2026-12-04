<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the database hosts configured on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListDatabaseHostsTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $hosts = DatabaseHost::query()->with('node')->withCount('databases')->orderBy('name')->get();

        return Response::structured([
            'database_hosts' => $hosts->map(fn (DatabaseHost $host) => AdminPresenter::databaseHost($host))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
