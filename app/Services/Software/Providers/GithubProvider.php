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

        $latestTag = $this->latestRelease($repo);
        $latestVersion = $this->normalizeVersion($latestTag);
        if (($source['update_strategy'] ?? 'reinstall') === 'image') {
            return $this->checkImageRelease($egg, $server, $source, $variables, $latestTag);
        }

        $versionVariable = $source['variables']['version'] ?? null;
        $installedVersion = $versionVariable
            ? $this->concrete($variables[$versionVariable] ?? null)
            : null;
        if ($installedVersion === null) {
            $installedVersion = $detector->detectGithubVersion($server, $this->fresh);
        }
        $installedVersion = $this->normalizeVersion($installedVersion);

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            if ($installedVersion === $latestVersion) {
                $updateAvailable = false;
            } elseif (preg_match('/^\d+(\.\d+)+/', $installedVersion) && preg_match('/^\d+(\.\d+)+/', $latestVersion)) {
                $updateAvailable = version_compare($installedVersion, $latestVersion) < 0;
            } else {
                $updateAvailable = true;
            }
        }

        $overrides = [];
        if ($versionVariable && $latestTag !== null) {
            $overrides[$versionVariable] = $latestTag;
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

    /**
     * @param array<string, mixed> $source
     * @param array<string, string> $variables
     *
     * @return array<string, mixed>
     */
    protected function checkImageRelease(
        Egg $egg,
        Server $server,
        array $source,
        array $variables,
        ?string $latestTag,
    ): array {
        $latestVersion = $this->normalizeVersion($latestTag);
        $versionVariable = $source['variables']['version'] ?? null;

        $installedVersion = $this->versionFromImage((string) $server->image);
        if ($installedVersion === null && $versionVariable) {
            $concrete = $this->concrete($variables[$versionVariable] ?? null);
            $installedVersion = $this->normalizeVersion($concrete);
        }

        $targetImage = $latestVersion !== null
            ? $this->findImageForVersion($egg, (string) $server->image, $latestVersion)
            : null;

        $updateAvailable = null;
        if ($installedVersion !== null && $latestVersion !== null) {
            if ($installedVersion === $latestVersion) {
                $updateAvailable = false;
            } elseif (preg_match('/^\d+(?:\.\d+)+/', $installedVersion) && preg_match('/^\d+(?:\.\d+)+/', $latestVersion)) {
                $updateAvailable = version_compare($installedVersion, $latestVersion) < 0;
            } else {
                $updateAvailable = true;
            }
        }

        $message = null;
        if ($updateAvailable === true && $targetImage === null) {
            $message = __('ui.server.software.update.image_unavailable', [
                'version' => $latestVersion ?? '',
            ]);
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
            'can_apply' => $targetImage !== null,
            'target_image' => $targetImage,
            'message' => $message,
            'variables' => $overrides,
        ]);
    }

    protected function normalizeVersion(?string $version): ?string
    {
        if ($version === null) {
            return null;
        }
        $version = ltrim(trim($version), 'vV');

        return $version !== '' ? $version : null;
    }

    protected function versionFromImage(string $image): ?string
    {
        $image = trim($image);
        if ($image === '') {
            return null;
        }
        $withoutDigest = strstr($image, '@', true);
        if (is_string($withoutDigest)) {
            $image = $withoutDigest;
        }

        $lastSlash = strrpos($image, '/');
        $colon = strrpos($image, ':');
        if ($colon === false || ($lastSlash !== false && $colon < $lastSlash)) {
            return null;
        }

        $tag = trim(substr($image, $colon + 1));
        if ($tag === '' || strtolower($tag) === 'latest') {
            return null;
        }
        if (!preg_match('/^[vV]?(\d+(?:\.\d+)+(?:[-+][0-9A-Za-z.-]+)?)$/', $tag, $matches)) {
            return null;
        }

        return $matches[1];
    }

    protected function findImageForVersion(Egg $egg, string $currentImage, string $version): ?string
    {
        $images = $egg->docker_images;
        if (!is_array($images)) {
            return null;
        }

        $matches = [];
        foreach ($images as $image) {
            if (!is_string($image) || trim($image) === '') {
                continue;
            }
            $candidateVersion = $this->versionFromImage($image);
            if ($candidateVersion !== null && strcasecmp($candidateVersion, $version) === 0) {
                $matches[] = $image;
            }
        }
        if ($matches === []) {
            return null;
        }

        $currentRepository = $this->imageRepository($currentImage);
        foreach ($matches as $image) {
            if ($currentRepository !== null && $this->imageRepository($image) === $currentRepository) {
                return $image;
            }
        }

        return $matches[0];
    }

    protected function imageRepository(string $image): ?string
    {
        $image = trim($image);
        if ($image === '') {
            return null;
        }
        $withoutDigest = strstr($image, '@', true);
        if (is_string($withoutDigest)) {
            $image = $withoutDigest;
        }

        $lastSlash = strrpos($image, '/');
        $colon = strrpos($image, ':');
        if ($colon !== false && ($lastSlash === false || $colon > $lastSlash)) {
            $image = substr($image, 0, $colon);
        }

        return $image !== '' ? $image : null;
    }

    protected function latestRelease(string $repo): ?string
    {
        try {
            $release = $this->getJson('https://api.github.com/repos/' . $repo . '/releases/latest', 1800);
            if (is_array($release) && empty($release['draft']) && empty($release['prerelease'])) {
                $tag = $release['tag_name'] ?? $release['name'] ?? null;
                if ($this->isUsableReleaseTag($tag)) {
                    return $tag;
                }
            }
        } catch (RuntimeException) {
            // Repository may only publish tags, fall through.
        }

        try {
            $releases = $this->getJson('https://api.github.com/repos/' . $repo . '/releases?per_page=30', 1800);
            foreach ($releases as $release) {
                if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                    continue;
                }
                $tag = $release['tag_name'] ?? $release['name'] ?? null;
                if ($this->isUsableReleaseTag($tag)) {
                    return $tag;
                }
            }
        } catch (RuntimeException) {
            // Fall back to repository tags.
        }

        try {
            $tags = $this->getJson('https://api.github.com/repos/' . $repo . '/tags?per_page=30', 1800);
            foreach ($tags as $tag) {
                $name = is_array($tag) ? ($tag['name'] ?? null) : (is_string($tag) ? $tag : null);
                if ($this->isUsableReleaseTag($name)) {
                    return $name;
                }
            }
        } catch (RuntimeException) {
            return null;
        }

        return null;
    }

    /**
     * @param mixed $tag
     */
    protected function isUsableReleaseTag($tag): bool
    {
        return is_string($tag)
            && preg_match('#^[A-Za-z0-9._+/@:-]{1,128}$#', $tag) === 1
            && !$this->isPrereleaseVersion($tag);
    }

    protected function isPrereleaseVersion(string $version): bool
    {
        return (bool) preg_match(
            '/(?:^|[-_.])(alpha|beta|rc|pre|preview|snapshot|dev|nightly|canary)(?:[-_.\d]|$)/i',
            $version,
        );
    }
}
