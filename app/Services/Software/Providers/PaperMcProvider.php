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

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $installedVersion = $installed['version'];
        $installedBuild = $installed['build'];

        $options = $this->channelOptions($project, $versions, $source);
        $currentChannel = $this->resolveCurrentChannel(
            $project,
            $options,
            $source,
            $variables,
            $installedVersion,
            $installedBuild,
        );

        $target = null;
        $targetChannel = null;
        foreach ($options as $option) {
            if ($option['value'] === $currentChannel) {
                $target = $option['variables'];
                $targetChannel = $option['value'];
                break;
            }
        }
        if ($target === null && $options !== []) {
            $target = $options[0]['variables'];
            $targetChannel = $options[0]['value'];
        }

        $versionVariable = $source['variables']['version'] ?? null;
        $buildVariable = $source['variables']['build'] ?? null;
        $targetVersion = $versionVariable && is_string($target[$versionVariable] ?? null)
            ? $target[$versionVariable]
            : null;
        $targetBuild = $buildVariable && is_string($target[$buildVariable] ?? null)
            ? $target[$buildVariable]
            : null;

        $updateAvailable = null;
        if ($installedVersion !== null && $targetVersion !== null) {
            if ($installedVersion !== $targetVersion) {
                $updateAvailable = $this->compareVersions($installedVersion, $targetVersion) < 0;
            } elseif ($installedBuild !== null && $targetBuild !== null) {
                $updateAvailable = (int) $targetBuild > (int) $installedBuild;
            }
        }

        $channel = $options === [] || $versionVariable === null ? null : [
            'variable' => $versionVariable,
            'current' => $currentChannel,
            'current_value' => $installedVersion !== null
                ? trim($installedVersion . ($installedBuild !== null ? ' · ' . $installedBuild : ''))
                : '',
            'options' => $options,
        ];

        return $this->result($source, [
            'label' => (string) ($source['label'] ?? ucfirst($project)),
            'installed_version' => $installedVersion,
            'installed_build' => $installedBuild,
            'latest_version' => $targetVersion,
            'latest_build' => $targetBuild,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $this->buildVariables($source, $targetVersion, $targetBuild),
            'channel' => $channel,
        ]);
    }

    /**
     * @param array<mixed> $versions
     * @param array<string, mixed> $source
     *
     * @return array<int, array{value: string, label: string, variables: array<string, string>}>
     */
    protected function channelOptions(string $project, array $versions, array $source): array
    {
        $candidates = $this->versionCandidates($versions);
        $options = [];

        $stable = $this->latestBuildForChannel($project, $candidates, 'STABLE');
        if ($stable !== null) {
            $options[] = $this->channelOption('stable', $stable['version'], $stable['build'], $source);
        }

        $newest = $candidates[0] ?? null;
        if ($newest !== null) {
            foreach (['beta' => 'BETA', 'alpha' => 'ALPHA'] as $value => $apiChannel) {
                $build = $this->buildForVersionChannel($project, $newest, $apiChannel);
                if ($build !== null) {
                    $options[] = $this->channelOption($value, $newest, $build, $source);
                }
            }
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $source
     *
     * @return array{value: string, label: string, variables: array<string, string>}
     */
    protected function channelOption(string $value, string $version, string $build, array $source): array
    {
        return [
            'value' => $value,
            'label' => $value,
            'variables' => $this->buildVariables($source, $version, $build),
        ];
    }

    /**
     * @param array<mixed> $versions
     *
     * @return array<int, string>
     */
    protected function versionCandidates(array $versions): array
    {
        $candidates = [];
        foreach ($versions as $group) {
            if (is_array($group)) {
                foreach ($group as $version) {
                    if (is_string($version) && $version !== '' && !isset($candidates[$version])) {
                        $candidates[$version] = true;
                    }
                }
            } elseif (is_string($group) && $group !== '' && !isset($candidates[$group])) {
                $candidates[$group] = true;
            }
        }

        $out = [];
        foreach (array_keys($candidates) as $version) {
            $version = (string) $version;
            if (!$this->isPrereleaseVersion($version)) {
                $out[] = $version;
            }
        }

        return $out;
    }

    /**
     * @param array<int, string> $candidates
     *
     * @return array{version: string, build: string}|null
     */
    protected function latestBuildForChannel(string $project, array $candidates, string $channel): ?array
    {
        $checked = 0;
        foreach ($candidates as $version) {
            if (++$checked > 12) {
                break;
            }
            $build = $this->buildForVersionChannel($project, $version, $channel);
            if ($build !== null) {
                return ['version' => $version, 'build' => $build];
            }
        }

        return null;
    }

    protected function buildForVersionChannel(string $project, string $version, string $channel): ?string
    {
        try {
            $builds = $this->getJson(
                'https://fill.papermc.io/v3/projects/' . rawurlencode($project)
                . '/versions/' . rawurlencode($version) . '/builds?channel=' . rawurlencode($channel),
                300,
            );
        } catch (\RuntimeException) {
            return null;
        }

        return $this->extractBuild($builds);
    }

    protected function resolveCurrentChannel(
        string $project,
        array $options,
        array $source,
        array $variables,
        ?string $installedVersion,
        ?string $installedBuild,
    ): ?string {
        if ($options === []) {
            return null;
        }

        foreach ($options as $option) {
            if ($option['variables'] === []) {
                continue;
            }
            $matches = true;
            foreach ($option['variables'] as $variable => $expected) {
                if (strcasecmp(trim((string) ($variables[$variable] ?? '')), $expected) !== 0) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return $option['value'];
            }
        }

        if ($installedVersion !== null && $installedBuild !== null) {
            $channel = $this->buildChannel($project, $installedVersion, $installedBuild);
            $mapped = match ($channel) {
                'STABLE', 'RECOMMENDED' => 'stable',
                'BETA' => 'beta',
                'ALPHA' => 'alpha',
                default => null,
            };
            if ($mapped !== null) {
                foreach ($options as $option) {
                    if ($option['value'] === $mapped) {
                        return $mapped;
                    }
                }
            }
        }

        return $options[0]['value'];
    }

    protected function buildChannel(string $project, string $version, string $build): ?string
    {
        try {
            $data = $this->getJson(
                'https://fill.papermc.io/v3/projects/' . rawurlencode($project)
                . '/versions/' . rawurlencode($version)
                . '/builds/' . rawurlencode($build),
                300,
            );
        } catch (\RuntimeException) {
            return null;
        }

        $channel = is_string($data['channel'] ?? null) ? strtoupper(trim($data['channel'])) : null;

        return $channel !== '' ? $channel : null;
    }

    protected function isPrereleaseVersion(string $version): bool
    {
        return (bool) preg_match(
            '/(?:^|[-_.])(alpha|beta|rc|pre|preview|snapshot|dev|nightly|canary)(?:[-_.\d]|$)/i',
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
