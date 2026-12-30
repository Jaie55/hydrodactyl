<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;
use RuntimeException;

class GithubProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $repo = is_string($source['repo'] ?? null) ? trim($source['repo']) : '';
        if ($repo === '') {
            return $this->result($source, [
                'can_update' => true,
                'message' => __('ui.server.software.update.unknown_source'),
            ]);
        }

        $latestVersion = $this->latestRelease($repo);

        $versionVariable = $source['variables']['version'] ?? null;
        $installedVersion = $versionVariable
            ? $this->concrete($variables[$versionVariable] ?? null)
            : null;
        if ($installedVersion === null) {
            $installedVersion = $detector->detectGithubVersion($server, $this->fresh);
        }

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            $installedClean = ltrim($installedVersion, 'vV');
            $latestClean = ltrim($latestVersion, 'vV');

            if ($installedClean === $latestClean) {
                $updateAvailable = false;
            } elseif (preg_match('/^\d+(\.\d+)+/', $installedClean) && preg_match('/^\d+(\.\d+)+/', $latestClean)) {
                $updateAvailable = version_compare($installedClean, $latestClean) < 0;
            } else {
                $updateAvailable = true;
            }
        }

        $overrides = [];
        if ($versionVariable && $latestVersion !== null) {
            $overrides[$versionVariable] = $latestVersion;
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

    protected function latestRelease(string $repo): ?string
    {
        try {
            $release = $this->getJson('https://api.github.com/repos/' . $repo . '/releases/latest', 1800);
            $tag = $release['tag_name'] ?? $release['name'] ?? null;
            if (is_string($tag) && $tag !== '') {
                return $tag;
            }
        } catch (RuntimeException) {
            // Repository may only publish tags, fall through.
        }

        $tags = array_values($this->getJson('https://api.github.com/repos/' . $repo . '/tags?per_page=1', 1800));
        $first = $tags[0] ?? null;
        if (!is_array($first)) {
            return null;
        }
        $name = $first['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }
}
