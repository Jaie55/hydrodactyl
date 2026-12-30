<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareChannelResolver;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

/**
 * Fabric and Quilt metadata providers. Both expose a list of game versions
 * and loader versions under the same shape.
 */
class FabricProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $isQuilt = ($source['provider'] ?? 'fabric') === 'quilt';
        $base = $isQuilt ? 'https://meta.quiltmc.org/v3' : 'https://meta.fabricmc.net/v2';

        $gameData = $this->getJson($base . '/versions/game', 600);
        $loaderData = $this->getJson($base . '/versions/loader', 600);

        $versionVariable = $source['variables']['version'] ?? null;
        $rawVersion = $versionVariable ? trim((string) ($variables[$versionVariable] ?? '')) : '';
        $snapshot = SoftwareChannelResolver::minecraftChannel($rawVersion) === 'snapshot';
        $latestGame = $this->firstGame($gameData, $snapshot);
        $latestLoader = $this->firstStable($loaderData);

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $targetVersion = $latestGame;

        $updateAvailable = null;
        if ($installedVersion !== null && $targetVersion !== null) {
            if ($installedVersion !== $targetVersion) {
                $updateAvailable = $this->compareVersions($installedVersion, $targetVersion) < 0;
            } elseif ($installedBuild !== null && $latestLoader !== null) {
                $updateAvailable = $this->compareVersions($installedBuild, $latestLoader) < 0;
            }
        }

        $overrides = [];
        $buildVariable = $source['variables']['build'] ?? null;
        if ($versionVariable && $targetVersion !== null) {
            $overrides[$versionVariable] = $snapshot ? 'snapshot' : 'latest';
        }
        if ($buildVariable && $latestLoader !== null) {
            $overrides[$buildVariable] = $latestLoader;
        }

        return $this->result($source, [
            'installed_version' => $installedVersion,
            'installed_build' => $installedBuild,
            'latest_version' => $targetVersion,
            'latest_build' => $latestLoader,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $overrides,
        ]);
    }

    /**
     * @return string|null
     */
    protected function firstGame(mixed $payload, bool $snapshot): ?string
    {
        $items = $payload;
        if (is_array($payload) && !array_is_list($payload)) {
            $items = $payload['versions'] ?? $payload['game'] ?? [];
        }
        if (!is_array($items)) {
            return null;
        }

        $fallback = null;
        foreach ($items as $item) {
            if (!is_array($item) || !is_scalar($item['version'] ?? null)) {
                continue;
            }
            $version = trim((string) $item['version']);
            if ($version === '') {
                continue;
            }
            $stable = !array_key_exists('stable', $item) || (bool) $item['stable'];
            $fallback ??= $version;
            if ($stable !== $snapshot) {
                return $version;
            }
        }

        return $fallback;
    }

    /**
     * @return string|null
     */
    protected function firstStable(mixed $payload): ?string
    {
        $items = $payload;
        if (is_array($payload) && !array_is_list($payload)) {
            $items = $payload['versions'] ?? $payload['game'] ?? $payload['loader'] ?? [];
        }
        if (!is_array($items)) {
            return null;
        }

        $firstAny = null;
        foreach ($items as $item) {
            $version = null;
            $stable = true;
            if (is_string($item)) {
                $version = $item;
            } elseif (is_array($item)) {
                $version = is_scalar($item['version'] ?? null) ? (string) $item['version'] : null;
                $stable = !array_key_exists('stable', $item) || (bool) $item['stable'];
            }

            if ($version === null || $version === '') {
                continue;
            }
            $firstAny ??= $version;
            if ($stable) {
                return $version;
            }
        }

        return $firstAny;
    }
}
