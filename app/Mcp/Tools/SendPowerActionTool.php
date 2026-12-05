<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Send a power action (start, stop, restart or kill) to a server.')]
#[IsDestructive]
class SendPowerActionTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $signal = (string) $request->get('signal');

        $permission = match ($signal) {
            'start' => Permission::ACTION_CONTROL_START,
            'stop', 'kill' => Permission::ACTION_CONTROL_STOP,
            'restart' => Permission::ACTION_CONTROL_RESTART,
            default => throw new DisplayException(__('exceptions.mcp.invalid_power_signal')),
        };

        $server = $this->server($request, $permission, true);

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'uuid' => $server->uuid,
                'signal' => $signal,
                'status' => 'would_send',
            ]);
        }

        $this->daemon->power($server)->setServer($server)->send($signal);

        Activity::event('server:power.' . strtolower($signal))->subject($server)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'signal' => $signal,
            'status' => 'accepted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'signal' => $schema->string()
                ->description('The power action to send.')
                ->enum(['start', 'stop', 'restart', 'kill'])
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the power action without sending it.')
                ->default(false),
        ];
    }
}
