<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Permission;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Completions\CompletionResponse;

trait CompletesServerArguments
{
    /**
     * @param array<string, mixed> $context
     */
    public function complete(string $argument, string $value, array $context): CompletionResponse
    {
        $user = request()->user() ?? auth()->user();

        if (!$user instanceof User || !McpScopes::allows($user, 'read')) {
            return CompletionResponse::empty();
        }

        return match ($argument) {
            'server' => $this->completeServers($user),
            'backup' => $this->completeBackups($user, $context['server'] ?? null),
            'schedule' => $this->completeSchedules($user, $context['server'] ?? null),
            'task' => $this->completeTasks($user, $context['server'] ?? null, $context['schedule'] ?? null),
            'allocation' => $this->completeAllocations($user, $context['server'] ?? null),
            'database' => $this->completeDatabases($user, $context['server'] ?? null),
            'user' => $user->root_admin && McpScopes::allows($user, 'admin') ? $this->completeUsers() : CompletionResponse::empty(),
            'node' => $user->root_admin && McpScopes::allows($user, 'admin') ? $this->completeNodes() : CompletionResponse::empty(),
            default => CompletionResponse::empty(),
        };
    }

    private function completeServers(User $user): CompletionResponse
    {
        $query = Server::query()->orderBy('name');

        if (!$user->root_admin) {
            $query->whereIn('servers.id', $user->accessibleServers()->select('servers.id'));
        }

        return CompletionResponse::match($query->limit(100)->pluck('uuid')->all());
    }

    private function completeBackups(User $user, mixed $serverUuid): CompletionResponse
    {
        $server = $this->serverForPermission($user, $serverUuid, Permission::ACTION_BACKUP_READ);

        if (is_null($server)) {
            return CompletionResponse::empty();
        }

        return CompletionResponse::match(
            $server->backups()->orderByDesc('created_at')->limit(100)->pluck('uuid')->all(),
        );
    }

    private function completeSchedules(User $user, mixed $serverUuid): CompletionResponse
    {
        $server = $this->serverForPermission($user, $serverUuid, Permission::ACTION_SCHEDULE_READ);

        if (is_null($server)) {
            return CompletionResponse::empty();
        }

        return CompletionResponse::match(
            $server->schedules()->orderBy('name')->limit(100)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        );
    }

    private function completeTasks(User $user, mixed $serverUuid, mixed $scheduleId): CompletionResponse
    {
        $server = $this->serverForPermission($user, $serverUuid, Permission::ACTION_SCHEDULE_READ);

        if (is_null($server) || !is_numeric($scheduleId)) {
            return CompletionResponse::empty();
        }

        /** @var \Pterodactyl\Models\Schedule|null $schedule */
        $schedule = $server->schedules()->whereKey((int) $scheduleId)->first();

        if (is_null($schedule)) {
            return CompletionResponse::empty();
        }

        return CompletionResponse::match(
            $schedule->tasks()->orderBy('sequence_id')->limit(100)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        );
    }

    private function completeAllocations(User $user, mixed $serverUuid): CompletionResponse
    {
        $server = $this->serverForPermission($user, $serverUuid, Permission::ACTION_ALLOCATION_READ);

        if (is_null($server)) {
            return CompletionResponse::empty();
        }

        return CompletionResponse::match(
            $server->allocations()->limit(100)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        );
    }

    private function completeDatabases(User $user, mixed $serverUuid): CompletionResponse
    {
        $server = $this->serverForPermission($user, $serverUuid, Permission::ACTION_DATABASE_READ);

        if (is_null($server)) {
            return CompletionResponse::empty();
        }

        return CompletionResponse::match(
            $server->databases()->orderBy('database')->limit(100)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        );
    }

    private function serverForPermission(User $user, mixed $serverUuid, string $permission): ?Server
    {
        $server = $this->resolveServer($user, $serverUuid);

        if (is_null($server) || $user->cannot($permission, $server)) {
            return null;
        }

        return $server;
    }

    private function completeUsers(): CompletionResponse
    {
        return CompletionResponse::match(
            User::query()->orderBy('username')->limit(100)->pluck('email')->all(),
        );
    }

    private function completeNodes(): CompletionResponse
    {
        return CompletionResponse::match(
            Node::query()->orderBy('name')->limit(100)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        );
    }

    private function resolveServer(User $user, mixed $uuid): ?Server
    {
        if (!is_string($uuid) || $uuid === '') {
            return null;
        }

        try {
            return app(ServerAccess::class)->resolve($user, $uuid);
        } catch (DisplayException) {
            return null;
        }
    }
}
