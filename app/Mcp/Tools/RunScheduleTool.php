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
use Pterodactyl\Services\Schedules\ProcessScheduleService;

#[Description('Run a server schedule immediately.')]
#[IsDestructive]
class RunScheduleTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ProcessScheduleService $process)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_SCHEDULE_UPDATE, true);
        $schedule = $this->access->schedule($server, (int) $request->get('schedule_id'));

        $this->process->handle($schedule, true);

        Activity::event('server:schedule.execute')
            ->subject($server, $schedule)
            ->property('name', $schedule->name)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'schedule_id' => $schedule->id,
            'status' => 'accepted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'schedule_id' => $schema->integer()
                ->description('The schedule ID, as returned by list-schedules.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
