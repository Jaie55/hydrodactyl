<?php

namespace Pterodactyl\Services\Software\Contracts;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

interface SoftwareUpdateProvider
{
    /**
     * Check whether the software installed by this egg has an update available.
     *
     * Implementations return a normalized array with the following keys:
     * provider, label, installed_version, installed_build, latest_version,
     * latest_build, update_available (?bool), can_update (bool), can_apply (bool),
     * target_image (?string), message (?string),
     * variables (array<string, string> of environment overrides to apply).
     *
     * @param array<string, mixed> $source
     * @param array<string, string> $variables
     *
     * @return array<string, mixed>
     */
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array;
}
