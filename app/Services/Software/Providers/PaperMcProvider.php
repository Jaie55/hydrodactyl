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
        [$targetVersion, $latestBuild] = $this->latestStableBuild($project, $versions);

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $updateAvailable = null;
        if ($installedVersion !== null && $targetVersion !== null) {
            if ($installedVersion !== $targetVersion) {
                $updateAvailable = $this->compareVersions($installedVersion, $targetVersion) < 0;
            } elseif ($installedBuild !== null && $latestBuild !== null) {
                $updateAvailable = (int) $latestBuild > (int) $installedBuild;
            }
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
     * PaperMC publishes experimental versions before they are promoted. Walk
     * the newest game versions and select the newest STABLE build instead of
     * treating BETA/ALPHA-only versions as the update target.
     *
     * @param array<mixed> $versions
     *
     * @return array{0: string|null, 1: string|null}
     */
    protected function latestStableBuild(string $project, array $versions): array
    {
        $candidates = [];
        foreach ($versions as $group) {
            if (is_array($group)) {
                foreach ($group as $version) {
                    if (is_string($version) && $version !== '') {
                        $candidates[$version] = true;
                    }
                }
            } elseif (is_string($group) && $group !== '') {
                $candidates[$group] = true;
            }
        }

        $checked = 0;
        foreach (array_keys($candidates) as $version) {
            $version = (string) $version;
            if ($this->isPrereleaseVersion($version)) {
                continue;
            }
            if (++$checked > 12) {
                break;
            }

            try {
                $builds = $this->getJson(
                    'https://fill.papermc.io/v3/projects/' . rawurlencode($project)
                    . '/versions/' . rawurlencode($version) . '/builds?channel=STABLE',
                    300,
                );
            } catch (\RuntimeException) {
                continue;
            }

            $build = $this->extractBuild($builds);
            if ($build !== null) {
                return [$version, $build];
            }
        }

        return [null, null];
    }

    protected function isPrereleaseVersion(string $version): bool
    {
        return (bool) preg_match(
            '/(?:^|[-_.])(alpha|beta|rc|pre|preview|snapshot)(?:[-_.\d]|$)/i',
            $version,
        );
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
            $value = $first['id'] ?? $first['build'] ?? $first['buildNumber'] ?? $first['number'] ?? null;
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
