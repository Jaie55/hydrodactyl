<?php

namespace Pterodactyl\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Laravel\Mcp\Server\Contracts\Completable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\CompletesServerArguments;

#[Description('Review or change a single task inside a server schedule.')]
class EditScheduleTaskPrompt extends Prompt implements Completable
{
    use CompletesServerArguments;
    use RequiresReadScope;

    protected string $name = 'edit-schedule-task';

    protected string $title = 'Edit Schedule Task';

    public function __construct(private ServerAccess $access)
    {
    }

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw ValidationException::withMessages(['auth' => __('exceptions.mcp.account_required')]);
        }

        $this->ensureReadScope($user);

        $validated = $request->validate([
            'server' => ['required', 'string'],
            'schedule' => ['required', 'integer'],
            'task' => ['required', 'integer'],
        ]);

        try {
            $server = $this->access->resolve($user, $validated['server']);
            $this->access->authorize($user, $server, Permission::ACTION_SCHEDULE_READ);
            $schedule = $this->access->schedule($server, (int) $validated['schedule']);
            $task = $this->access->task($schedule, (int) $validated['task']);
        } catch (DisplayException $exception) {
            throw ValidationException::withMessages(['task' => $exception->getMessage()]);
        }

        return Response::text(implode("\n", [
            sprintf('Review task #%d of the schedule "%s" on "%s" (UUID: %s).', $task->id, $schedule->name, $server->name, $server->uuid),
            '',
            'Use read-only tools first:',
            '- list-schedules to confirm the schedule and task sequence.',
            '- get-server-activity to see recent runs and failures.',
            '',
            'Summarize the action, payload and time offset, and flag anything unsafe.',
            'Do not update or delete the task without explicit confirmation. If the user confirms, use update-schedule-task or delete-schedule-task with an idempotency_key.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server that owns the schedule.', true),
            new Argument('schedule', 'ID of the schedule.', true),
            new Argument('task', 'ID of the task to review.', true),
        ];
    }
}
