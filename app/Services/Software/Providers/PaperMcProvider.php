<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

/**
 * PaperMC Fill v3 API provider. Covers Paper, Folia, Velocity, Waterfall and
 * Travertine using the same official endpoints their install scripts use.
 */
class PaperMcProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $project = strtolower((string) ($source['project'] ?? 'paper'));
        $projectData = $this->getJson('https://fill.papermc.io/v3/projects/' . rawurlencode($project), 600);

        $versions = is_array($projectData['versions'] ?? null) ? $projectData['versions'] : [];
        $allVersions = $this->flattenVersions($versions);
        $latestVersion = $this->latestVersion($versions);

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $targetVersion = ($installedVersion !== null && in_array($installedVersion, $allVersions, true))
            ? $installedVersion
            : $latestVersion;

        $latestBuild = null;
        if ($targetVersion !== null && $targetVersion !== '') {
            $buildData = $this->getJson(
                'https://fill.papermc.io/v3/projects/' . rawurlencode($project)
                . '/versions/' . rawurlencode($targetVersion),
                300,
            );
            $latestBuild = $this->extractBuild($buildData['builds'] ?? []);
        }

        $updateAvailable = null;
        if ($installedVersion !== null && $installedBuild !== null && $latestBuild !== null) {
            $updateAvailable = $installedVersion !== $targetVersion
                || (int) $latestBuild > (int) $installedBuild;
        }

        return $this->result($source, [
            'label' => (string) ($source['label'] ?? ucfirst($project)),
            'installed_version' => $installedVersion,
            'installed_build' => $installedBuild,
            'latest_version' => $targetVersion,
            'latest_build' => $latestBuild,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $this->buildVariables($source, $targetVersion, $latestBuild),
        ]);
    }

    /**
     * @param array<mixed> $versions
     *
     * @return array<int, string>
     */
    protected function flattenVersions(array $versions): array
    {
        $all = [];
        foreach ($versions as $group) {
            if (is_array($group)) {
                foreach ($group as $version) {
                    if (is_string($version) && $version !== '') {
                        $all[] = $version;
                    }
                }
            } elseif (is_string($group) && $group !== '') {
                $all[] = $group;
            }
        }

        return $all;
    }

    /**
     * The PaperMC project endpoint lists version groups newest first; the
     * first entry is the group currently advertised as latest.
     *
     * @param array<mixed> $versions
     */
    protected function latestVersion(array $versions): ?string
    {
        foreach ($versions as $group) {
            if (is_array($group)) {
                foreach ($group as $version) {
                    if (is_string($version) && $version !== '') {
                        return $version;
                    }
                }
            } elseif (is_string($group) && $group !== '') {
                return $group;
            }
        }

        return null;
    }

    protected function extractBuild(mixed $builds): ?string
    {
        if (!is_array($builds)) {
            return null;
        }

        $first = $builds[0] ?? null;
        if (is_scalar($first)) {
            return (string) $first;
        }
        if (is_array($first)) {
            $value = $first['build'] ?? $first['buildNumber'] ?? $first['number'] ?? null;
            if (is_scalar($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $source
     *
     * @return array<string, string>
     */
    protected function buildVariables(array $source, ?string $version, ?string $build): array
    {
        $out = [];
        $versionVariable = $source['variables']['version'] ?? null;
        $buildVariable = $source['variables']['build'] ?? null;

        if ($versionVariable && $version !== null) {
            $out[$versionVariable] = $version;
        }
        if ($buildVariable && $build !== null) {
            $out[$buildVariable] = $build;
        }

        return $out;
    }
}
