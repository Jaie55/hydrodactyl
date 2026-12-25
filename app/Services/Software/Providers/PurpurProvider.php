<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class PurpurProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $project = $this->getJson('https://api.purpurmc.org/v2/purpur', 600);
        $versions = is_array($project['versions'] ?? null) ? $project['versions'] : [];
        $latestVersion = is_string($project['metadata']['current'] ?? null)
            ? $project['metadata']['current']
            : ($versions !== [] ? (string) end($versions) : null);

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $targetVersion = $latestVersion;

        $latestBuild = null;
        if ($targetVersion !== null) {
            $versionData = $this->getJson(
                'https://api.purpurmc.org/v2/purpur/' . rawurlencode($targetVersion),
                300,
            );
            $value = $versionData['builds']['latest'] ?? null;
            if (is_scalar($value)) {
                $latestBuild = (string) $value;
            }
        }

        $updateAvailable = null;
        if ($installedVersion !== null && $targetVersion !== null) {
            if ($installedVersion !== $targetVersion) {
                $updateAvailable = $this->compareVersions($installedVersion, $targetVersion) < 0;
            } elseif ($installedBuild !== null && $latestBuild !== null) {
                $updateAvailable = (int) $latestBuild > (int) $installedBuild;
            }
        }

        $overrides = [];
        if (($source['variables']['version'] ?? null) && $targetVersion !== null) {
            $overrides[$source['variables']['version']] = $targetVersion;
        }
        if (($source['variables']['build'] ?? null) && $latestBuild !== null) {
            $overrides[$source['variables']['build']] = $latestBuild;
        }

        return $this->result($source, [
            'installed_version' => $installedVersion,
            'installed_build' => $installedBuild,
            'latest_version' => $targetVersion,
            'latest_build' => $latestBuild,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $overrides,
        ]);
    }
}
