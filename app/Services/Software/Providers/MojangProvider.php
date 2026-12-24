<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class MojangProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $manifest = $this->getJson('https://launchermeta.mojang.com/mc/game/version_manifest.json', 600);
        $latestVersion = is_string($manifest['latest']['release'] ?? null) ? $manifest['latest']['release'] : null;

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            $updateAvailable = $this->compareVersions($installedVersion, $latestVersion) < 0;
        }

        $overrides = [];
        $versionVariable = $source['variables']['version'] ?? null;
        if ($versionVariable && $latestVersion !== null) {
            $overrides[$versionVariable] = $latestVersion;
        }

        return $this->result($source, [
            'installed_version' => $installedVersion,
            'installed_build' => null,
            'latest_version' => $latestVersion,
            'latest_build' => null,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $overrides,
        ]);
    }
}
