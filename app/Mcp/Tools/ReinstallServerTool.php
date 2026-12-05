<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Servers\ReinstallServerService;

#[Description('Reinstall a server using its current egg and startup configuration.')]
#[IsDestructive]
class ReinstallServerTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ReinstallServerService $reinstall)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_SETTINGS_REINSTALL, true);

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'uuid' => $server->uuid,
                'status' => 'would_reinstall',
            ]);
        }

        $this->reinstall->handle($server);

        Activity::event('server:reinstall')->subject($server)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'status' => 'accepted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the reinstall without touching the server.')
                ->default(false),
        ];
    }
}
