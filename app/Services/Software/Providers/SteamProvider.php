<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

/**
 * SteamCMD apps are updated by re-running the egg installer (steamcmd
 * +app_update). The installed build id is read from the appmanifest SteamCMD
 * writes in the server directory, then compared with the build id for the
 * selected Steam branch from the public SteamCMD app info API. The legacy
 * UpToDateCheck endpoint is kept as a fallback for apps missing app info.
 */
class SteamProvider extends AbstractSoftwareProvider
{
    public function check(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        SoftwareInstalledVersionDetector $detector,
    ): array {
        $appId = $source['app_id'] ?? null;
        if (!is_int($appId) || $appId <= 0) {
            return $this->result($source, [
                'can_update' => true,
                'message' => __('ui.server.software.update.unknown_source'),
            ]);
        }

        $build = $detector->detectSteamBuild($server, $appId);
        $branchVariable = $source['variables']['branch'] ?? null;
        $rawBranch = $branchVariable
            ? trim((string) ($variables[$branchVariable] ?? ''))
            : '';
        $selectedBranch = $rawBranch === '' ? 'public' : $rawBranch;

        $branches = $this->branches($appId);
        $branch = null;
        if ($branches !== []) {
            if (is_array($branches[$selectedBranch] ?? null)) {
                $branch = $branches[$selectedBranch];
            } else {
                foreach ($branches as $key => $info) {
                    if (strcasecmp((string) $key, $selectedBranch) === 0 && is_array($info)) {
                        $branch = $info;
                        $selectedBranch = (string) $key;
                        break;
                    }
                }
            }
        }
        $channel = $branchVariable ? $this->buildChannel($branches, $rawBranch, $branchVariable) : null;

        if (is_array($branch) && is_scalar($branch['buildid'] ?? null)) {
            $latestVersion = trim((string) $branch['buildid']);
            if ($build === null) {
                return $this->result($source, [
                    'installed_version' => null,
                    'installed_build' => null,
                    'latest_version' => $latestVersion !== '' ? $latestVersion : null,
                    'latest_build' => null,
                    'update_available' => null,
                    'can_update' => true,
                    'message' => __('ui.server.software.update.steam_unknown_build'),
                    'variables' => [],
                    'channel' => $channel,
                ]);
            }

            $updateAvailable = $latestVersion !== ''
                ? $this->compareVersions($build, $latestVersion) < 0
                : null;

            return $this->result($source, [
                'installed_version' => $build,
                'installed_build' => null,
                'latest_version' => $latestVersion !== '' ? $latestVersion : null,
                'latest_build' => null,
                'update_available' => $updateAvailable,
                'can_update' => true,
                'message' => null,
                'variables' => [],
                'channel' => $channel,
            ]);
        }

        if ($branches !== [] && $branch === null) {
            return $this->result($source, [
                'installed_version' => $build,
                'installed_build' => null,
                'latest_version' => null,
                'latest_build' => null,
                'update_available' => null,
                'can_update' => true,
                'message' => __('ui.server.software.update.steam_branch_unavailable', [
                    'branch' => $selectedBranch,
                ]),
                'variables' => [],
                'channel' => $channel,
            ]);
        }

        if ($build === null) {
            return $this->result($source, [
                'installed_version' => null,
                'installed_build' => null,
                'latest_version' => null,
                'latest_build' => null,
                'update_available' => null,
                'can_update' => true,
                'message' => __('ui.server.software.update.steam_unknown_build'),
                'variables' => [],
                'channel' => $channel,
            ]);
        }

        return $this->fallbackUpToDateCheck($source, $build, $channel);
    }

    /**
     * @param array<string, mixed> $source
     * @param array<string, mixed>|null $channel
     *
     * @return array<string, mixed>
     */
    protected function fallbackUpToDateCheck(array $source, string $build, ?array $channel): array
    {
        $appId = (int) $source['app_id'];
        try {
            $payload = $this->getJson(
                'https://api.steampowered.com/ISteamApps/UpToDateCheck/v1/?appid=' . $appId . '&version=' . rawurlencode($build),
                300,
            );
        } catch (\Throwable) {
            return $this->result($source, [
                'installed_version' => $build,
                'installed_build' => null,
                'latest_version' => null,
                'latest_build' => null,
                'update_available' => null,
                'can_update' => true,
                'message' => __('ui.server.software.update.steam_check_unavailable'),
                'variables' => [],
                'channel' => $channel,
            ]);
        }
        $response = is_array($payload['response'] ?? null) ? $payload['response'] : [];
        $upToDate = $response['up_to_date'] ?? null;
        if (!is_bool($upToDate)) {
            return $this->result($source, [
                'installed_version' => $build,
                'installed_build' => null,
                'latest_version' => null,
                'latest_build' => null,
                'update_available' => null,
                'can_update' => true,
                'message' => __('ui.server.software.update.steam_check_unavailable'),
                'variables' => [],
                'channel' => $channel,
            ]);
        }

        $updateAvailable = !$upToDate;
        $requiredVersion = $response['required_version'] ?? null;
        $latestVersion = is_scalar($requiredVersion) && (string) $requiredVersion !== ''
            ? (string) $requiredVersion
            : null;

        return $this->result($source, [
            'installed_version' => $build,
            'installed_build' => null,
            'latest_version' => $latestVersion,
            'latest_build' => null,
            'update_available' => $updateAvailable,
            'can_update' => true,
            'message' => null,
            'variables' => [],
            'channel' => $channel,
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function branches(int $appId): array
    {
        try {
            $payload = $this->getJson('https://api.steamcmd.net/v1/info/' . $appId, 600);
        } catch (\Throwable) {
            return [];
        }

        $data = $payload['data'] ?? null;
        if (!is_array($data)) {
            return [];
        }
        $app = $data[(string) $appId] ?? $data[$appId] ?? null;
        if (!is_array($app) && count($data) === 1) {
            $first = reset($data);
            $app = is_array($first) ? $first : null;
        }
        if (!is_array($app)) {
            return [];
        }

        $branches = $app['depots']['branches'] ?? $app['branches'] ?? [];
        if (!is_array($branches)) {
            return [];
        }

        $result = [];
        foreach ($branches as $key => $info) {
            if (is_array($info)) {
                $result[(string) $key] = $info;
            }
        }

        return $result;
    }

    /**
     * @param array<string, array<string, mixed>> $branches
     *
     * @return array{variable: string, current: string|null, current_value: string, options: array<int, array{value: string, label: string, display: string|null}>}|null
     */
    protected function buildChannel(array $branches, string $rawBranch, string $variable): ?array
    {
        $options = [];
        $normalizedRaw = $rawBranch === '' || strcasecmp($rawBranch, 'public') === 0 ? '' : $rawBranch;

        foreach ($branches as $key => $info) {
            $key = (string) $key;
            if (!is_array($info) || !is_scalar($info['buildid'] ?? null)) {
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9_.-]+$/', $key)) {
                continue;
            }
            if (!empty($info['pwdrequired']) || !empty($info['private'])) {
                continue;
            }

            $isPublic = $key === 'public';
            $value = $isPublic ? '' : $key;
            $description = trim((string) ($info['description'] ?? ''));
            $display = $isPublic ? null : ($description !== '' ? $key . ' · ' . $description : $key);
            $options[] = [
                'value' => $value,
                'label' => $isPublic ? 'stable' : $key,
                'display' => $display,
            ];
        }

        if (count($options) <= 1) {
            return null;
        }

        usort($options, static function (array $a, array $b): int {
            if ($a['value'] === '' && $b['value'] !== '') {
                return -1;
            }
            if ($b['value'] === '' && $a['value'] !== '') {
                return 1;
            }

            return strcasecmp($a['value'], $b['value']);
        });

        $current = null;
        foreach ($options as $option) {
            if (strcasecmp($option['value'], $normalizedRaw) === 0) {
                $current = $option['value'];
                break;
            }
        }

        return [
            'variable' => $variable,
            'current' => $current,
            'current_value' => $rawBranch,
            'options' => $options,
        ];
    }
}
