<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Illuminate\Support\Arr;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get the live state and resource usage of a server.')]
#[IsReadOnly]
class GetServerResourcesTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, null, true);
        $details = $this->daemon->server($server)->setServer($server)->getDetails();

        return Response::structured([
            'uuid' => $server->uuid,
            'current_state' => Arr::get($details, 'state', 'stopped'),
            'is_suspended' => Arr::get($details, 'is_suspended', false),
            'resources' => [
                'memory_bytes' => Arr::get($details, 'utilization.memory_bytes', 0),
                'cpu_absolute' => Arr::get($details, 'utilization.cpu_absolute', 0),
                'disk_bytes' => Arr::get($details, 'utilization.disk_bytes', 0),
                'network_rx_bytes' => Arr::get($details, 'utilization.network.rx_bytes', 0),
                'network_tx_bytes' => Arr::get($details, 'utilization.network.tx_bytes', 0),
                'uptime' => Arr::get($details, 'utilization.uptime', 0),
            ],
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
            'current_state' => $schema->string(),
            'is_suspended' => $schema->boolean(),
            'resources' => $schema->object([
                'memory_bytes' => $schema->integer(),
                'cpu_absolute' => $schema->number(),
                'disk_bytes' => $schema->integer(),
                'network_rx_bytes' => $schema->integer(),
                'network_tx_bytes' => $schema->integer(),
                'uptime' => $schema->integer(),
            ]),
        ];
    }
}
