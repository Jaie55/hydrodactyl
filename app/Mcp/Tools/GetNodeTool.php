<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get a node by ID or UUID. Requires a root administrator.')]
#[IsReadOnly]
class GetNodeTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));
        $node->loadCount(['servers', 'allocations']);

        return Response::structured([
            'node' => AdminPresenter::node($node) + [
                'allocations_count' => (int) $node->allocations_count,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])
                ->description('Node ID or UUID.')
                ->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->object([
                'id' => $schema->integer(),
                'uuid' => $schema->string(),
                'name' => $schema->string(),
                'description' => $schema->string()->nullable(),
                'location' => $schema->object(),
                'fqdn' => $schema->string(),
                'internal_fqdn' => $schema->string()->nullable(),
                'scheme' => $schema->string(),
                'behind_proxy' => $schema->boolean(),
                'public' => $schema->boolean(),
                'maintenance_mode' => $schema->boolean(),
                'daemon_type' => $schema->string()->nullable(),
                'daemon_listen' => $schema->integer(),
                'daemon_sftp' => $schema->integer(),
                'daemon_base' => $schema->string(),
                'memory' => $schema->integer(),
                'memory_overallocate' => $schema->integer(),
                'disk' => $schema->integer(),
                'disk_overallocate' => $schema->integer(),
                'upload_size' => $schema->integer(),
                'servers_count' => $schema->integer(),
                'created_at' => $schema->string()->nullable(),
                'allocations_count' => $schema->integer(),
            ]),
        ];
    }
}
