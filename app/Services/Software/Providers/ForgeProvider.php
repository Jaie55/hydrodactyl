<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class ForgeProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $payload = $this->getJson('https://files.minecraftforge.net/maven/net/minecraftforge/forge/promotions_slim.json', 600);
        $promos = is_array($payload['promos'] ?? null) ? $payload['promos'] : [];

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $targetVersion = $this->latestPromotedMinecraft($promos) ?? $installedVersion;

        $buildType = 'recommended';
        $buildTypeVariable = $source['variables']['build_type'] ?? null;
        if ($buildTypeVariable) {
            $candidate = strtolower(trim((string) ($variables[$buildTypeVariable] ?? '')));
            if (in_array($candidate, ['recommended', 'latest'], true)) {
                $buildType = $candidate;
            }
        }

        $latestBuild = null;
        if ($targetVersion !== null) {
            $key = $targetVersion . '-' . $buildType;
            if (!isset($promos[$key]) && $buildType === 'recommended') {
                $key = $targetVersion . '-latest';
            }
            if (isset($promos[$key]) && is_scalar($promos[$key])) {
                $latestBuild = (string) $promos[$key];
            }
        }

        $installedBuildNormalized = $installedBuild;
        if (
            $installedBuildNormalized !== null
            && $installedVersion !== null
            && str_starts_with($installedBuildNormalized, $installedVersion . '-')
        ) {
            $installedBuildNormalized = substr($installedBuildNormalized, strlen($installedVersion) + 1);
        }

        $updateAvailable = null;
        if ($installedVersion !== null && $targetVersion !== null) {
            if ($installedVersion !== $targetVersion) {
                $updateAvailable = $this->compareVersions($installedVersion, $targetVersion) < 0;
            } elseif ($installedBuildNormalized !== null && $latestBuild !== null) {
                $updateAvailable = $this->compareVersions($installedBuildNormalized, $latestBuild) < 0;
            }
        }

        $overrides = [];
        $versionVariable = $source['variables']['version'] ?? null;
        $buildVariable = $source['variables']['build'] ?? null;
        if ($versionVariable && $targetVersion !== null) {
            $overrides[$versionVariable] = $targetVersion;
        }
        if ($buildVariable && $targetVersion !== null && $latestBuild !== null) {
            // The Forge installer script expects the full Maven artifact version
            // (for example 1.20.1-47.4.22) when FORGE_VERSION is pinned.
            $overrides[$buildVariable] = $targetVersion . '-' . $latestBuild;
        }

        return $this->result($source, [
            'installed_version' => $installedVersion,
            'installed_build' => $installedBuildNormalized,
            'latest_version' => $targetVersion,
            'latest_build' => $latestBuild,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $overrides,
        ]);
    }

    /**
     * @param array<string, mixed> $promos
     */
    protected function latestPromotedMinecraft(array $promos): ?string
    {
        $latest = null;
        foreach ($promos as $key => $value) {
            if (!preg_match('/^(\d+\.\d+(?:\.\d+)?)-latest$/', (string) $key, $matches)) {
                continue;
            }
            $version = $matches[1];
            if ($latest === null || $this->compareVersions($version, $latest) > 0) {
                $latest = $version;
            }
        }

        return $latest;
    }
}
