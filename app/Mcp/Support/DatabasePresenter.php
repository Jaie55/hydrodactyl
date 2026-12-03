<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Permission;
use Illuminate\Contracts\Encryption\Encrypter;

class DatabasePresenter
{
    public function __construct(private Encrypter $encrypter)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function present(User $user, Server $server, Database $database, bool $includePassword = false): array
    {
        $database->loadMissing('host');

        $data = [
            'id' => $database->id,
            'name' => $database->database,
            'username' => $database->username,
            'host' => [
                'address' => $database->host->host,
                'port' => $database->host->port,
            ],
            'connections_from' => $database->remote,
            'max_connections' => $database->max_connections,
        ];

        if ($includePassword && $user->can(Permission::ACTION_DATABASE_VIEW_PASSWORD, $server)) {
            $data['password'] = $this->encrypter->decrypt($database->password);
        }

        return $data;
    }
}
