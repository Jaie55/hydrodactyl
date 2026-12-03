<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Contracts\Elytra\Job;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Elytra\ElytraJobService;

class ElytraJobAccess
{
    /**
     * Resolve a job handler, converting unknown job types into a display error.
     */
    public static function handler(ElytraJobService $jobs, string $type): Job
    {
        try {
            return $jobs->getJobHandler($type);
        } catch (\Throwable $exception) {
            throw new DisplayException($exception->getMessage(), $exception);
        }
    }

    /**
     * Ensure the server runs on the Elytra daemon.
     */
    public static function ensureElytra(Server $server): void
    {
        if (strtolower((string) $server->node->daemonType) !== 'elytra') {
            throw new DisplayException(__('exceptions.mcp.elytra_only'));
        }
    }

    /**
     * Authorize an operation on a job using the permissions declared by its handler.
     *
     * @param array<string, mixed> $job
     */
    public static function authorize(User $user, Server $server, array $job, Job $handler, string $operation): void
    {
        $permissions = $handler->getRequiredPermissions($operation, (string) $job['type']);

        if (is_null($permissions)) {
            throw new DisplayException(__('exceptions.mcp.job_operation_unavailable'));
        }

        foreach ($permissions as $permission) {
            if ($user->cannot($permission, $server)) {
                throw new DisplayException(__('exceptions.mcp.permission_denied', ['permission' => $permission]));
            }
        }
    }
}
