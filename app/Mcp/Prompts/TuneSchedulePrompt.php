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

#[Description('Review and tune a server schedule with its tasks.')]
class TuneSchedulePrompt extends Prompt implements Completable
{
    use CompletesServerArguments;
    use RequiresReadScope;

    protected string $name = 'tune-schedule';

    protected string $title = 'Tune Schedule';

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
        ]);

        try {
            $server = $this->access->resolve($user, $validated['server']);
            $this->access->authorize($user, $server, Permission::ACTION_SCHEDULE_READ);
            $schedule = $this->access->schedule($server, (int) $validated['schedule']);
        } catch (DisplayException $exception) {
            throw ValidationException::withMessages(['schedule' => $exception->getMessage()]);
        }

        return Response::text(implode("\n", [
            sprintf('Review the schedule "%s" on the server "%s" (UUID: %s).', $schedule->name, $server->name, $server->uuid),
            '',
            'Use read-only tools first:',
            '- list-schedules to inspect the cron expression, active state and tasks.',
            '- get-server-activity to check recent schedule runs.',
            '- get-server-startup if a task depends on startup variables or the Docker image.',
            '',
            'Then explain:',
            '1. Whether the cron expression matches the intended cadence and timezone.',
            '2. Whether any task is redundant, out of order or missing.',
            '3. Whether the schedule should run only when the server is online.',
            '',
            'Do not change the schedule or its tasks without explicit confirmation. When the user confirms, use update-schedule or update-schedule-task with an idempotency_key.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server that owns the schedule.', true),
            new Argument('schedule', 'ID of the schedule to review.', true),
        ];
    }
}
