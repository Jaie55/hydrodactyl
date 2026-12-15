<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Schedules\ScheduleTaskSequenceService;

#[Description('Delete a task from a server schedule.')]
#[IsDestructive]
class DeleteScheduleTaskTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ScheduleTaskSequenceService $sequence)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_SCHEDULE_UPDATE, true);
        $schedule = $this->access->schedule($server, (int) $request->get('schedule_id'));
        $task = $this->access->task($schedule, (int) $request->get('task_id'));

        if ($task->is_queued || $task->is_processing) {
            throw new DisplayException(__('exceptions.client.schedules.task_queued'));
        }

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'uuid' => $server->uuid,
                'schedule_id' => $schedule->id,
                'task_id' => (int) $request->get('task_id'),
                'status' => 'would_delete',
            ]);
        }

        $sequenceId = $task->sequence_id;
        $task->delete();

        $maxSequenceId = (int) $schedule->tasks()->max('sequence_id');
        $this->sequence->shift($schedule, $sequenceId + 1, $maxSequenceId, -1);

        Activity::event('server:task.delete')
            ->subject($server, $schedule, $task)
            ->property('name', $schedule->name)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'schedule_id' => $schedule->id,
            'task_id' => (int) $request->get('task_id'),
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
            'task_id' => $schema->integer()
                ->description('The task ID, as returned by list-schedules.')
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
