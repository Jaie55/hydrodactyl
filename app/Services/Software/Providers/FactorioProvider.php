<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class FactorioProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $versionVariable = $source['variables']['version'] ?? null;
        $selected = $versionVariable
            ? strtolower(trim((string) ($variables[$versionVariable] ?? 'latest')))
            : 'latest';
        $channel = $selected === 'experimental' ? 'experimental' : 'stable';

        $releases = $this->getJson('https://factorio.com/api/latest-releases', 1800);
        $latestVersion = $releases[$channel]['headless'] ?? null;
        $latestVersion = is_scalar($latestVersion) ? trim((string) $latestVersion) : null;
        if ($latestVersion === '') {
            $latestVersion = null;
        }

        $installedVersion = $detector->readJsonValue($server, 'data/base/info.json', 'version');
        if ($installedVersion === null && $versionVariable) {
            $installedVersion = $this->concrete($variables[$versionVariable] ?? null);
        }

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            $updateAvailable = $this->compareVersions($installedVersion, $latestVersion) < 0;
        }

        $overrides = [];
        if ($versionVariable && $latestVersion !== null) {
            $overrides[$versionVariable] = $channel === 'experimental' ? 'experimental' : 'latest';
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
