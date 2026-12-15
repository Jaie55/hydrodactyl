<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\SchedulePayload;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\SchedulePresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Repositories\Eloquent\ScheduleRepository;

#[Description('Create a cron schedule for a server.')]
class CreateScheduleTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ScheduleRepository $schedules)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_SCHEDULE_CREATE, true);
        $data = SchedulePayload::validated($request);
        $nextRunAt = SchedulePayload::nextRunAt($data);

        /** @var Schedule $schedule */
        $schedule = $this->schedules->create([
            'server_id' => $server->id,
            ...SchedulePayload::attributes($data, $nextRunAt),
        ]);

        Activity::event('server:schedule.create')
            ->subject($server, $schedule)
            ->property('name', $schedule->name)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'schedule' => SchedulePresenter::present($schedule->refresh()),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'name' => $schema->string()->description('Schedule name.')->required(),
            'minute' => $schema->string()->description('Cron minute field.')->default('*'),
            'hour' => $schema->string()->description('Cron hour field.')->default('*'),
            'day_of_month' => $schema->string()->description('Cron day-of-month field.')->default('*'),
            'month' => $schema->string()->description('Cron month field.')->default('*'),
            'day_of_week' => $schema->string()->description('Cron day-of-week field.')->default('*'),
            'is_active' => $schema->boolean()->description('Whether the schedule is active.')->default(true),
            'only_when_online' => $schema->boolean()->description('Only run while the server is online.')->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
