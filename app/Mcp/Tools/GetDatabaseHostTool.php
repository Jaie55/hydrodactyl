<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get a database host. Requires a root administrator.')]
#[IsReadOnly]
class GetDatabaseHostTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $host = $this->findDatabaseHost($request->get('database_host'));
        $host->loadCount('databases')->loadMissing('node');

        return Response::structured([
            'database_host' => AdminPresenter::databaseHost($host),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'database_host' => $schema->integer()->description('Database host ID.')->required(),
        ];
    }
}
