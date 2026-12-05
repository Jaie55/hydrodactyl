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
use GuzzleHttp\Exception\BadResponseException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

#[Description('Send a command to the server console.')]
#[IsDestructive]
class SendConsoleCommandTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_CONTROL_CONSOLE, true);
        $command = (string) $request->get('command');

        if (trim($command) === '') {
            throw new DisplayException(__('exceptions.mcp.empty_command'));
        }

        try {
            $this->daemon->command($server)->setServer($server)->send($command);
        } catch (DaemonConnectionException $exception) {
            $previous = $exception->getPrevious();

            if ($previous instanceof BadResponseException && $previous->getResponse()->getStatusCode() === 502) {
                throw new DisplayException(__('exceptions.mcp.server_offline'), $exception);
            }

            throw $exception;
        }

        Activity::event('server:console.command')->subject($server)->property('command', $command)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'command' => $command,
            'status' => 'sent',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'command' => $schema->string()
                ->description('The console command to send.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
