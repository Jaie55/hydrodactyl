<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Illuminate\Contracts\Container\Container;
use Pterodactyl\Services\Elytra\ElytraJobService;
use Pterodactyl\Repositories\Wings\DaemonBackupRepository as WingsDaemon;
use Pterodactyl\Services\Backups\Wings\DeleteBackupService as WingsDelete;
use Pterodactyl\Services\Backups\Wings\InitiateBackupService as WingsInitiate;
use Pterodactyl\Repositories\Calagopus\DaemonBackupRepository as CalagopusDaemon;
use Pterodactyl\Services\Backups\Calagopus\DeleteBackupService as CalagopusDelete;
use Pterodactyl\Services\Backups\Calagopus\InitiateBackupService as CalagopusInitiate;

class BackupGateway
{
    public function __construct(private Container $container, private ElytraJobService $elytra)
    {
    }

    public function isElytra(Server $server): bool
    {
        return strtolower((string) $server->node->daemonType) === 'elytra';
    }

    /**
     * @return WingsInitiate|CalagopusInitiate
     */
    public function initiator(Server $server): object
    {
        return $this->container->make($this->isCalagopus($server)
            ? CalagopusInitiate::class
            : WingsInitiate::class);
    }

    /**
     * @return WingsDelete|CalagopusDelete
     */
    public function deleter(Server $server): object
    {
        return $this->container->make($this->isCalagopus($server)
            ? CalagopusDelete::class
            : WingsDelete::class);
    }

    /**
     * @return WingsDaemon|CalagopusDaemon
     */
    public function daemon(Server $server): object
    {
        return $this->container->make($this->isCalagopus($server)
            ? CalagopusDaemon::class
            : WingsDaemon::class);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function submitElytra(Server $server, string $jobType, array $data, User $user): array
    {
        return $this->elytra->submitJob($server, $jobType, $data, $user);
    }

    private function isCalagopus(Server $server): bool
    {
        return strtolower((string) $server->node->daemonType) === 'calagopus';
    }
}
