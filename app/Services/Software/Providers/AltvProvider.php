<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class AltvProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $build = strtolower(trim((string) ($variables['BUILD'] ?? 'release')));
        if ($build === '' || !preg_match('/^[a-z0-9_-]+$/', $build)) {
            $build = 'release';
        }

        $data = $this->getJson(
            'https://cdn.alt-mp.com/server/' . rawurlencode($build) . '/x64_linux/update.json',
            600,
        );
        $latestVersion = is_scalar($data['version'] ?? null) ? trim((string) $data['version']) : null;
        if ($latestVersion === '') {
            $latestVersion = null;
        }

        $installedVersion = $detector->readJsonValue($server, 'update.json', 'version');

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            if ($installedVersion === $latestVersion) {
                $updateAvailable = false;
            } elseif (preg_match('/^\d+(?:\.\d+)+/', $installedVersion) && preg_match('/^\d+(?:\.\d+)+/', $latestVersion)) {
                $updateAvailable = $this->compareVersions($installedVersion, $latestVersion) < 0;
            } else {
                $updateAvailable = true;
            }
        }

        return $this->result($source, [
            'installed_version' => $installedVersion,
            'installed_build' => null,
            'latest_version' => $latestVersion,
            'latest_build' => null,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => [],
        ]);
    }
}
