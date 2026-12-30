<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class NeoForgeProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $payload = $this->getJson(
            'https://maven.neoforged.net/api/maven/versions/releases/net/neoforged/neoforge',
            600,
        );
        $versions = array_values(array_filter(
            is_array($payload['versions'] ?? null) ? $payload['versions'] : [],
            'is_string',
        ));

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $buildType = 'recommended';
        $buildTypeVariable = $source['variables']['build_type'] ?? null;
        if ($buildTypeVariable) {
            $candidate = strtolower(trim((string) ($variables[$buildTypeVariable] ?? '')));
            if (in_array($candidate, ['recommended', 'latest'], true)) {
                $buildType = $candidate;
            }
        }

        $matching = $versions;
        if ($buildType !== 'latest') {
            $stable = array_values(array_filter(
                $matching,
                static fn (string $version): bool => !preg_match(
                    '/-(?:alpha|beta|rc|pre|preview|snapshot|dev|nightly)(?:[-_.\d]|$)/i',
                    $version,
                ),
            ));
            if ($stable !== []) {
                $matching = $stable;
            }
        }

        $latestBuild = $matching === [] ? null : (string) end($matching);

        $targetVersion = $latestBuild !== null
            ? $this->minecraftFromNeoForge($latestBuild)
            : $installedVersion;

        $updateAvailable = null;
        if ($installedVersion !== null && $targetVersion !== null) {
            if ($installedVersion !== $targetVersion) {
                $updateAvailable = $this->compareVersions($installedVersion, $targetVersion) < 0;
            } elseif ($installedBuild !== null && $latestBuild !== null) {
                $updateAvailable = $this->compareVersions($installedBuild, $latestBuild) < 0;
            }
        }

        $overrides = [];
        $versionVariable = $source['variables']['version'] ?? null;
        $buildVariable = $source['variables']['build'] ?? null;
        if ($versionVariable && $targetVersion !== null) {
            $overrides[$versionVariable] = $targetVersion;
        }
        if ($buildVariable && $latestBuild !== null) {
            $overrides[$buildVariable] = $latestBuild;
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

    protected function minecraftFromNeoForge(string $neoforgeVersion): ?string
    {
        $clean = preg_replace('/-.*$/', '', $neoforgeVersion) ?? $neoforgeVersion;
        $parts = explode('.', $clean);
        if (count($parts) < 2 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])) {
            return null;
        }

        return $parts[1] === '0'
            ? '1.' . $parts[0]
            : '1.' . $parts[0] . '.' . $parts[1];
    }
}
