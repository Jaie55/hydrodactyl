<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Server;
use Illuminate\Contracts\Container\Container;

class DaemonGateway
{
    public function __construct(private Container $container)
    {
    }

    /**
     * Return the server repository for the node's daemon type.
     */
    public function server(Server $server): object
    {
        return $this->make($server, 'DaemonServerRepository');
    }

    /**
     * Return the file repository for the node's daemon type.
     */
    public function files(Server $server): object
    {
        return $this->make($server, 'DaemonFileRepository');
    }

    /**
     * Return the power repository for the node's daemon type.
     */
    public function power(Server $server): object
    {
        return $this->make($server, 'DaemonPowerRepository');
    }

    /**
     * Return the command repository for the node's daemon type.
     */
    public function command(Server $server): object
    {
        return $this->make($server, 'DaemonCommandRepository');
    }

    private function make(Server $server, string $class): object
    {
        $namespace = match (strtolower((string) $server->node->daemonType)) {
            'elytra' => 'Pterodactyl\\Repositories\\Elytra',
            'calagopus' => 'Pterodactyl\\Repositories\\Calagopus',
            default => 'Pterodactyl\\Repositories\\Wings',
        };

        return $this->container->make($namespace . '\\' . $class);
    }
}
