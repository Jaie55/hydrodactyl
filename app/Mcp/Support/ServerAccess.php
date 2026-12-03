<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;

class ServerAccess
{
    /**
     * Resolve a server by UUID and ensure the user can access it.
     */
    public function resolve(User $user, string $uuid): Server
    {
        $server = Server::query()
            ->with(['node', 'egg', 'allocation'])
            ->where('uuid', $uuid)
            ->first();

        if (
            is_null($server)
            || (!$user->root_admin && $user->id !== $server->owner_id
                && !$server->subusers()->where('user_id', $user->id)->exists())
        ) {
            throw new DisplayException(__('exceptions.mcp.server_not_found'));
        }

        return $server;
    }

    /**
     * Ensure the user has the given permission for the server.
     */
    public function authorize(User $user, Server $server, string $permission): void
    {
        if ($user->cannot($permission, $server)) {
            throw new DisplayException(__('exceptions.mcp.permission_denied', ['permission' => $permission]));
        }
    }

    /**
     * Ensure the server is in a state that allows the action to run.
     */
    public function ensureAvailable(Server $server): void
    {
        try {
            $server->validateCurrentState();
        } catch (ServerStateConflictException $exception) {
            throw new DisplayException($exception->getMessage(), $exception);
        }
    }

    /**
     * Find an allocation that belongs to the server.
     */
    public function allocation(Server $server, int $allocationId): Allocation
    {
        /** @var Allocation|null $allocation */
        $allocation = $server->allocations()->whereKey($allocationId)->first();

        if (is_null($allocation)) {
            throw new DisplayException(__('exceptions.mcp.allocation_not_found'));
        }

        return $allocation;
    }

    /**
     * Find a subuser that belongs to the server.
     */
    public function subuser(Server $server, int $subuserId): Subuser
    {
        /** @var Subuser|null $subuser */
        $subuser = $server->subusers()->whereKey($subuserId)->first();

        if (is_null($subuser)) {
            throw new DisplayException(__('exceptions.mcp.subuser_not_found'));
        }

        return $subuser;
    }

    /**
     * Find a database that belongs to the server.
     */
    public function database(Server $server, int $databaseId): Database
    {
        /** @var Database|null $database */
        $database = $server->databases()->whereKey($databaseId)->first();

        if (is_null($database)) {
            throw new DisplayException(__('exceptions.mcp.database_not_found'));
        }

        return $database;
    }

    /**
     * Find a schedule that belongs to the server.
     */
    public function schedule(Server $server, int $scheduleId): Schedule
    {
        /** @var Schedule|null $schedule */
        $schedule = $server->schedules()->whereKey($scheduleId)->first();

        if (is_null($schedule)) {
            throw new DisplayException(__('exceptions.mcp.schedule_not_found'));
        }

        return $schedule;
    }

    /**
     * Find a backup that belongs to the server.
     */
    public function backup(Server $server, string $uuid): Backup
    {
        /** @var Backup|null $backup */
        $backup = $server->backups()->where('uuid', $uuid)->first();

        if (is_null($backup)) {
            throw new DisplayException(__('exceptions.mcp.backup_not_found'));
        }

        return $backup;
    }

    /**
     * Find a task that belongs to the schedule.
     */
    public function task(Schedule $schedule, int $taskId): Task
    {
        /** @var Task|null $task */
        $task = $schedule->tasks()->whereKey($taskId)->first();

        if (is_null($task)) {
            throw new DisplayException(__('exceptions.mcp.task_not_found'));
        }

        return $task;
    }
}
