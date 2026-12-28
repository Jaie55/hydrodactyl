<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Task;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\TaskPresenter;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Mcp\Support\ScheduleTaskPayload;
use Pterodactyl\Repositories\Eloquent\TaskRepository;
use Pterodactyl\Services\Schedules\ScheduleTaskSequenceService;

#[Description('Add a task to a server schedule.')]
class CreateScheduleTaskTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private TaskRepository $tasks,
        private ScheduleTaskSequenceService $sequence,
        private ConnectionInterface $connection,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_SCHEDULE_UPDATE, true);
        $schedule = $this->access->schedule($server, (int) $request->get('schedule_id'));

        $data = ScheduleTaskPayload::validated($request);
        $this->authorizeAction($user, $server, (string) $data['action'], $data['payload'] ?? null);

        $limit = (int) config('pterodactyl.client_features.schedules.per_schedule_task_limit', 10);
        if ($schedule->tasks()->count() >= $limit) {
            throw new DisplayException(__('exceptions.client.schedules.task_limit', ['limit' => $limit]));
        }

        if ($server->backup_limit === 0 && $data['action'] === Task::ACTION_BACKUP) {
            throw new DisplayException(__('exceptions.client.schedules.backup_limit_zero'));
        }

        /** @var Task $task */
        $task = $this->connection->transaction(function () use ($schedule, $data) {
            /** @var Task|null $lastTask */
            $lastTask = $schedule->tasks()->orderByDesc('sequence_id')->first();
            $sequenceId = ($lastTask->sequence_id ?? 0) + 1;
            $requested = (int) ($data['sequence_id'] ?? $sequenceId);

            if ($requested < 1) {
                $requested = 1;
            }

            if ($requested < $sequenceId) {
                $this->sequence->shift($schedule, $requested, $sequenceId - 1, 1);
                $sequenceId = $requested;
            }

            /** @var Task $task */
            $task = $this->tasks->create([
                'schedule_id' => $schedule->id,
                'sequence_id' => $sequenceId,
                'action' => $data['action'],
                'payload' => $data['payload'] ?? '',
                'time_offset' => (int) $data['time_offset'],
                'continue_on_failure' => (bool) ($data['continue_on_failure'] ?? false),
            ]);

            return $task;
        });

        Activity::event('server:task.create')
            ->subject($server, $schedule, $task)
            ->property(['name' => $schedule->name, 'action' => $task->action, 'payload' => $task->payload])
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'schedule_id' => $schedule->id,
            'task' => TaskPresenter::present($task),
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
            'action' => $schema->string()
                ->description('Task action: command, power or backup.')
                ->enum(['command', 'power', 'backup'])
                ->required(),
            'payload' => $schema->string()
                ->description('Command, power signal or backup name, depending on the action.'),
            'time_offset' => $schema->integer()
                ->description('Seconds after the schedule runs (0-900).')
                ->required(),
            'sequence_id' => $schema->integer()
                ->description('Optional position in the task sequence.'),
            'continue_on_failure' => $schema->boolean()
                ->description('Continue with the next task if this one fails.')
                ->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }

    protected function scopeForRequest(Request $request): string
    {
        return in_array($request->get('action'), ['command', 'power'], true)
            ? 'destructive'
            : parent::scopeForRequest($request);
    }
}
