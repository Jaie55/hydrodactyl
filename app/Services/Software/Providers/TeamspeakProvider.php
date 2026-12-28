<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class TeamspeakProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $versionVariable = $source['variables']['version'] ?? null;

        $data = $this->getJson('https://teamspeak.com/versions/server.json', 1800);
        $latestVersion = $data['linux']['x86_64']['version'] ?? null;
        $latestVersion = is_scalar($latestVersion) ? trim((string) $latestVersion) : null;
        if ($latestVersion === '') {
            $latestVersion = null;
        }

        $installedVersion = $detector->detectTeamspeakVersion($server);
        if ($installedVersion === null && $versionVariable) {
            $installedVersion = $this->concrete($variables[$versionVariable] ?? null);
        }

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            $updateAvailable = $this->compareVersions($installedVersion, $latestVersion) < 0;
        }

        $overrides = [];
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
