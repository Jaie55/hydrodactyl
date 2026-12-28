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
use Pterodactyl\Repositories\Eloquent\ScheduleRepository;

#[Description('Delete a server schedule.')]
#[IsDestructive]
class DeleteScheduleTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ScheduleRepository $schedules)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_SCHEDULE_DELETE, true);
        $schedule = $this->access->schedule($server, (int) $request->get('schedule_id'));

        $name = $schedule->name;

        if ($this->dryRun($request)) {
            $preview = [
                'uuid' => $server->uuid,
                'schedule_id' => (int) $request->get('schedule_id'),
                'status' => 'would_delete',
            ];

            if ($user->can(Permission::ACTION_SCHEDULE_READ, $server)) {
                $preview['name'] = $name;
            }

            return $this->dryRunResponse($preview);
        }

        $this->schedules->delete($schedule->id);

        Activity::event('server:schedule.delete')
            ->subject($server, $schedule)
            ->property('name', $name)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'schedule_id' => (int) $request->get('schedule_id'),
            'status' => 'deleted',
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
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
