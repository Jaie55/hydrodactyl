<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareChannelResolver;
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
        $versionVariable = $source['variables']['version'] ?? null;
        $rawVersion = $versionVariable ? trim((string) ($variables[$versionVariable] ?? '')) : '';
        $snapshot = SoftwareChannelResolver::minecraftChannel($rawVersion) === 'snapshot';
        $latestVersion = is_string($manifest['latest'][$snapshot ? 'snapshot' : 'release'] ?? null)
            ? $manifest['latest'][$snapshot ? 'snapshot' : 'release']
            : null;

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            if ($this->isSnapshot($installedVersion) || $this->isSnapshot($latestVersion)) {
                $updateAvailable = strcasecmp($installedVersion, $latestVersion) !== 0;
            } else {
                $updateAvailable = $this->compareVersions($installedVersion, $latestVersion) < 0;
            }
        }

        $overrides = [];
        if ($versionVariable && $latestVersion !== null) {
            $overrides[$versionVariable] = $snapshot ? 'snapshot' : 'latest';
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

    protected function isSnapshot(string $version): bool
    {
        return SoftwareChannelResolver::minecraftChannel($version) === 'snapshot';
    }
}
