<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Permission;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\SchedulePresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the schedules configured for a server.')]
#[IsReadOnly]
class ListSchedulesTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_SCHEDULE_READ, true);
        $server->loadMissing('schedules.tasks');

        return Response::structured([
            'uuid' => $server->uuid,
            'schedules' => $server->schedules
                ->map(fn (Schedule $schedule) => SchedulePresenter::present($schedule))
                ->values()
                ->all(),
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
}
