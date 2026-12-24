<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class GenericProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        return $this->result($source, [
            'can_update' => true,
            'update_available' => null,
            'message' => __('ui.server.software.update.generic_available'),
            'variables' => [],
        ]);
    }
}
