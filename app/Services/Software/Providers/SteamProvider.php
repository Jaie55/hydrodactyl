<?php

namespace Pterodactyl\Services\Software\Providers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

/**
 * SteamCMD apps are updated by re-running the egg installer (steamcmd
 * +app_update). The installed build id is read from the appmanifest SteamCMD
 * writes in the server directory, then checked against Steam's public
 * UpToDateCheck endpoint.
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
        if ($build === null) {
            return $this->result($source, [
                'can_update' => true,
                'message' => __('ui.server.software.update.steam_unknown_build'),
            ]);
        }

        $payload = $this->getJson(
            'https://api.steampowered.com/ISteamApps/UpToDateCheck/v1/?appid=' . $appId . '&version=' . rawurlencode($build),
            300,
        );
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
            'message' => $updateAvailable ? __('ui.server.software.update.steam_update_available') : null,
            'variables' => [],
        ]);
    }
}
