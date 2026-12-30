<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareChannelResolver;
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

        $rawVersion = $versionVariable ? trim((string) ($variables[$versionVariable] ?? '')) : '';
        $inferredChannel = $this->inferChannel($rawVersion, $releases);
        $resolvedChannel = (new SoftwareChannelResolver())->resolve($source, $variables, $inferredChannel);

        return $this->result($source, [
            'installed_version' => $installedVersion,
            'installed_build' => null,
            'latest_version' => $latestVersion,
            'latest_build' => null,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'variables' => $overrides,
            'channel' => $resolvedChannel,
        ]);
    }

    /**
     * @param array<string, mixed> $releases
     */
    protected function inferChannel(string $version, array $releases): ?string
    {
        $version = trim($version);
        if ($version === '' || in_array(strtolower($version), ['latest', 'experimental'], true)) {
            return null;
        }

        $stableRelease = is_array($releases['stable'] ?? null) ? $releases['stable'] : [];
        $experimentalRelease = is_array($releases['experimental'] ?? null) ? $releases['experimental'] : [];
        $stable = is_scalar($stableRelease['headless'] ?? null)
            ? trim((string) $stableRelease['headless'])
            : '';
        $experimental = is_scalar($experimentalRelease['headless'] ?? null)
            ? trim((string) $experimentalRelease['headless'])
            : '';
        if ($stable === '' && $experimental === '') {
            return null;
        }

        if ($stable !== '' && $experimental !== '') {
            if ($this->compareVersions($experimental, $stable) !== 0) {
                if ($this->compareVersions($version, $experimental) === 0) {
                    return 'experimental';
                }
                if ($this->compareVersions($version, $stable) > 0) {
                    return 'experimental';
                }
            }

            return 'latest';
        }

        $known = $stable !== '' ? $stable : $experimental;
        if ($stable !== '') {
            return $this->compareVersions($version, $known) <= 0 ? 'latest' : null;
        }

        return $this->compareVersions($version, $known) >= 0 ? 'experimental' : null;
    }
}
