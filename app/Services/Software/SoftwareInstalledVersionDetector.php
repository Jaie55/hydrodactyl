<?php

namespace Pterodactyl\Services\Software;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Calagopus\DaemonFileRepository as CalagopusFileRepository;
use Pterodactyl\Repositories\Elytra\DaemonFileRepository as ElytraFileRepository;
use Pterodactyl\Repositories\Wings\DaemonFileRepository as WingsFileRepository;

/**
 * Reads small version markers from a server through the existing daemon file
 * API. The panel never executes commands inside the server container.
 */
class SoftwareInstalledVersionDetector
{
    public function __construct(
        private WingsFileRepository $wings,
        private ElytraFileRepository $elytra,
        private CalagopusFileRepository $calagopus,
    ) {
    }

    /**
     * Detect the installed Minecraft version/build (or mod loader) for known
     * Minecraft providers, combining egg variables with markers written by the
     * server itself.
     *
     * @param array<string, mixed> $source
     * @param array<string, string> $variables
     *
     * @return array{version: string|null, build: string|null}
     */
    public function detectMinecraft(Server $server, array $source, array $variables): array
    {
        $versionVar = $source['variables']['version'] ?? null;
        $buildVar = $source['variables']['build'] ?? null;

        $markers = $this->readMinecraftMarkers($server);
        $version = $markers['version'];
        $build = $markers['build'];

        $provider = (string) ($source['provider'] ?? '');
        if (
            in_array($provider, ['vanilla', 'fabric', 'quilt', 'papermc', 'purpur'], true)
            && ($version === null || ($build === null && in_array($provider, ['papermc', 'purpur'], true)))
        ) {
            $fileMetadata = $this->detectMinecraftFileMetadata($server, $variables);
            $version ??= $fileMetadata['version'];
            $build ??= $fileMetadata['build'];
        }

        $version ??= $versionVar ? $this->concrete($variables[$versionVar] ?? null) : null;
        $build ??= $buildVar ? $this->concrete($variables[$buildVar] ?? null) : null;

        // Forge variables sometimes carry the full artifact version (1.20.1-47.4.22).
        if ($version === null && $build !== null && preg_match('/^(\d+\.\d+(?:\.\d+)?)-(.+)$/', $build, $matches)) {
            $version = $matches[1];
        }

        return [
            'version' => $version,
            'build' => $build,
        ];
    }

    /**
     * Detect the installed Minecraft version/build from local layouts and JAR
     * metadata. Fabric/Quilt keep the game jar under versions/<version>/;
     * PaperMC and Vanilla ship jars whose metadata identifies the build.
     *
     * @param array<string, string> $variables
     *
     * @return array{version: string|null, build: string|null}
     */
    public function detectMinecraftFileMetadata(Server $server, array $variables): array
    {
        try {
            $versions = $this->repository($server)->setServer($server)->getDirectory('versions');
            $candidates = [];
            foreach ($versions as $item) {
                if (!is_array($item) || ($item['directory'] ?? false) !== true) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '' || $name === '.' || $name === '..') {
                    continue;
                }
                if (preg_match('/^[0-9A-Za-z][0-9A-Za-z._+-]*$/', $name)) {
                    $candidates[] = $name;
                }
            }
            if ($candidates !== []) {
                sort($candidates, SORT_NATURAL);

                return ['version' => end($candidates) ?: null, 'build' => null];
            }
        } catch (\Throwable) {
            // Fabric/Quilt layouts are optional; fall back to inspecting jars.
        }

        return $this->detectMinecraftJarMetadata($server, $variables);
    }

    /**
     * @param array<string, string> $variables
     */
    public function detectMinecraftVersionFromFiles(Server $server, array $variables): ?string
    {
        return $this->detectMinecraftFileMetadata($server, $variables)['version'];
    }

    /**
     * @param array<string, string> $variables
     *
     * @return array{version: string|null, build: string|null}
     */
    public function detectMinecraftJarMetadata(Server $server, array $variables): array
    {
        try {
            $items = $this->repository($server)->setServer($server)->getDirectory('/');
        } catch (\Throwable) {
            return ['version' => null, 'build' => null];
        }

        $jars = [];
        foreach ($items as $item) {
            if (!is_array($item) || ($item['file'] ?? false) !== true) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $size = (int) ($item['size'] ?? 0);
            if ($name === '' || $size <= 0 || $size > 134217728 || !str_ends_with(strtolower($name), '.jar')) {
                continue;
            }
            $jars[$name] = $item;
        }
        if ($jars === []) {
            return ['version' => null, 'build' => null];
        }

        $configured = trim((string) ($variables['SERVER_JARFILE'] ?? $variables['SERVER_JAR'] ?? ''));
        $preferred = array_values(array_unique(array_filter([
            $configured,
            'server.jar',
            'minecraft-server.jar',
        ])));
        $ordered = [];
        foreach ($preferred as $name) {
            if (isset($jars[$name])) {
                $ordered[$name] = $jars[$name];
            }
        }
        foreach ($jars as $name => $item) {
            if (!isset($ordered[$name])) {
                $ordered[$name] = $item;
            }
        }

        foreach ($ordered as $name => $item) {
            $metadata = $this->readMinecraftJarMetadata($server, $name, $item);
            if ($metadata['version'] !== null || $metadata['build'] !== null) {
                return $metadata;
            }
        }

        return ['version' => null, 'build' => null];
    }

    /**
     * @param array<string, string> $variables
     */
    public function detectMinecraftJarVersion(Server $server, array $variables): ?string
    {
        return $this->detectMinecraftJarMetadata($server, $variables)['version'];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array{version: string|null, build: string|null}
     */
    protected function readMinecraftJarMetadata(Server $server, string $name, array $item): array
    {
        $signature = (string) ($item['modified'] ?? '') . '|' . (string) ($item['size'] ?? '');
        $key = 'software-update:minecraft-jar:v2:' . (int) $server->id . ':' . md5($name);
        $cached = Cache::get($key);
        if (is_array($cached) && ($cached['signature'] ?? null) === $signature) {
            return [
                'version' => is_string($cached['version'] ?? null) && $cached['version'] !== ''
                    ? $cached['version']
                    : null,
                'build' => is_string($cached['build'] ?? null) && $cached['build'] !== ''
                    ? $cached['build']
                    : null,
            ];
        }

        $temporary = tempnam(sys_get_temp_dir(), 'hydro-mc-jar-');
        if ($temporary === false) {
            return ['version' => null, 'build' => null];
        }

        try {
            $this->repository($server)->setServer($server)->downloadFile($name, $temporary, 134217728);
            $metadata = $this->parseMinecraftJarMetadata($temporary);
            Cache::put($key, [
                'signature' => $signature,
                'version' => $metadata['version'],
                'build' => $metadata['build'],
            ], 3600);

            return $metadata;
        } catch (\Throwable) {
            return ['version' => null, 'build' => null];
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * @return array{version: string|null, build: string|null}
     */
    public function parseMinecraftJarMetadata(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['version' => null, 'build' => null];
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return ['version' => null, 'build' => null];
        }

        try {
            $version = null;
            $versionEntry = $zip->statName('version.json');
            $versionSize = is_array($versionEntry) ? (int) ($versionEntry['size'] ?? 0) : 0;
            if ($versionSize >= 0 && $versionSize <= 65536) {
                $contents = $zip->getFromName('version.json');
                if (is_string($contents)) {
                    $data = json_decode($contents, true);
                    $id = is_array($data) ? ($data['id'] ?? null) : null;
                    if (is_string($id) && trim($id) !== '') {
                        $version = trim($id);
                    }
                }
            }

            $build = null;
            $entryLimit = min($zip->numFiles, 50000);
            for ($i = 0; $i < $entryLimit; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name) || !str_starts_with($name, 'META-INF/libraries/io/papermc/')) {
                    continue;
                }
                if (preg_match('#/[^/]+\.build\.(\d+)(?:-[^/]+)?/#i', $name, $matches)) {
                    $build = $matches[1];
                    break;
                }
            }

            return ['version' => $version, 'build' => $build];
        } finally {
            $zip->close();
        }
    }

    public function parseMinecraftJarVersion(string $path): ?string
    {
        return $this->parseMinecraftJarMetadata($path)['version'];
    }

    /**
     * Read a version marker from files commonly shipped by GitHub projects,
     * used when the egg has no explicit version variable.
     */
    public function detectGithubVersion(Server $server, bool $fresh = false): ?string
    {
        $key = self::githubVersionCacheKey((int) $server->id);
        if (!$fresh && Cache::has($key)) {
            $cached = Cache::get($key);

            return is_array($cached) && is_string($cached['version'] ?? null) && $cached['version'] !== ''
                ? $cached['version']
                : null;
        }

        $version = null;
        foreach ([
            'Changelog.html',
            'Directory.Build.props',
            'package.json',
            'composer.json',
            'VERSION',
            'version.txt',
            'ServerPlugins/TShockAPI.deps.json',
            'TShockAPI.deps.json',
        ] as $path) {
            $contents = $this->readFile($server, $path, 65536);
            if ($contents === null) {
                continue;
            }

            $version = $this->parseGithubVersionFile($path, $contents);
            if ($version !== null) {
                break;
            }
        }

        Cache::put($key, ['version' => $version], 300);

        return $version;
    }

    public static function githubVersionCacheKey(int $serverId): string
    {
        return 'software-update:github-version:' . $serverId;
    }

    public static function forgetGithubVersion(int $serverId): void
    {
        Cache::forget(self::githubVersionCacheKey($serverId));
    }

    public function parseGithubVersionFile(string $path, string $contents): ?string
    {
        $filename = strtolower(basename($path));

        if ($filename === 'changelog.html') {
            if (preg_match('#/releases/tag/([^"\'<>\s]+)#i', $contents, $matches)) {
                return trim(rawurldecode($matches[1]), " \t\n\r\0\x0B'\"");
            }

            return null;
        }

        if ($filename === 'directory.build.props') {
            if (preg_match('/<Version>\s*([^<\s]+)\s*<\/Version>/i', $contents, $matches)) {
                return $matches[1];
            }

            return null;
        }

        if ($filename === 'package.json' || $filename === 'composer.json') {
            $data = json_decode($contents, true);
            $version = is_array($data) ? ($data['version'] ?? null) : null;

            return is_string($version) && trim($version) !== '' ? trim($version) : null;
        }

        if ($filename === 'tshockapi.deps.json') {
            $data = json_decode($contents, true);
            $targets = is_array($data) && is_array($data['targets'] ?? null) ? $data['targets'] : [];
            foreach ($targets as $target) {
                if (!is_array($target)) {
                    continue;
                }
                foreach (array_keys($target) as $package) {
                    if (preg_match('#^TShockAPI/([^/]+)$#i', (string) $package, $matches)) {
                        $version = trim($matches[1]);

                        return $version !== '' ? $version : null;
                    }
                }
            }

            return null;
        }

        if ($filename === 'version' || $filename === 'version.txt') {
            $line = strtok($contents, "\r\n");
            if (is_string($line) && preg_match('/^v?\d+(?:\.\d+)+/', trim($line))) {
                return trim($line);
            }
        }

        return null;
    }

    public function readJsonValue(Server $server, string $path, string $key): ?string
    {
        $contents = $this->readFile($server, $path, 65536);
        if ($contents === null) {
            return null;
        }

        $data = json_decode($contents, true);
        $value = is_array($data) ? ($data[$key] ?? null) : null;

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    public function detectTeamspeakVersion(Server $server): ?string
    {
        $contents = $this->readFile($server, 'CHANGELOG', 65536);
        if ($contents !== null && preg_match('/Server Release\s+v?([0-9]+(?:\.[0-9]+)+)/i', $contents, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Read the build id SteamCMD wrote for an app.
     */
    public function detectSteamBuild(Server $server, int $appId): ?string
    {
        foreach ([
            "steamapps/appmanifest_{$appId}.acf",
            "steamapps/appmanifest_{$appId}.ACF",
            "appmanifest_{$appId}.acf",
            "steamcmd/steamapps/appmanifest_{$appId}.acf",
        ] as $path) {
            $contents = $this->readFile($server, $path, 65536);
            if ($contents !== null && preg_match('/"buildid"\s+"(\d+)"/i', $contents, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * @return array{version: string|null, build: string|null}
     */
    public function readMinecraftMarkers(Server $server): array
    {
        $version = null;
        $build = null;

        foreach (['version_history.json', '.paper/version_history.json'] as $path) {
            $history = $this->readFile($server, $path, 65536);
            if ($history === null) {
                continue;
            }
            $parsed = $this->parseVersionHistory($history);
            $version ??= $parsed['version'];
            $build ??= $parsed['build'];
            if ($version !== null && $build !== null) {
                break;
            }
        }

        if ($version === null || $build === null) {
            $log = $this->readFile($server, 'logs/latest.log', 1048576);
            if ($log !== null) {
                $parsed = $this->parseServerLog($log);
                $version ??= $parsed['version'];
                $build ??= $parsed['build'];
            }
        }

        return ['version' => $version, 'build' => $build];
    }

    /**
     * @return array{version: string|null, build: string|null}
     */
    public function parseVersionHistory(string $contents): array
    {
        $version = null;
        $build = null;

        $data = json_decode($contents, true);
        $current = is_array($data) ? ($data['currentVersion'] ?? null) : null;
        if (!is_string($current) || $current === '') {
            return ['version' => null, 'build' => null];
        }

        if (preg_match('/MC:\s*([^) ]+)/i', $current, $matches)) {
            $version = $matches[1];
        } elseif (preg_match('/^\d+(?:\.\d+)+(?:[-+][\w.-]+)?$/', $current)) {
            $version = $current;
        }

        if (preg_match('/git-(?:Paper|Purpur|Folia|Velocity)-(\d+)/i', $current, $matches)) {
            $build = $matches[1];
        } elseif (preg_match('/^(\d+(?:\.\d+)+(?:-[A-Za-z0-9]+)?)-(\d+)-[0-9a-f]+/i', $current, $matches)) {
            $version ??= $matches[1];
            $build = $matches[2];
        } elseif (preg_match('/\b(\d+\.\d+(?:\.\d+)?-\d+\.\d+(?:\.\d+)*)\b/', $current, $matches)) {
            $build = $matches[1];
        }

        return ['version' => $version, 'build' => $build];
    }

    /**
     * Best-effort parser for common Minecraft server startup log lines.
     *
     * @return array{version: string|null, build: string|null}
     */
    public function parseServerLog(string $log): array
    {
        $version = null;
        $build = null;

        if (preg_match('/Starting minecraft server version\s+([0-9][^\s,)]*)/i', $log, $matches)) {
            $version = $matches[1];
        }

        if (preg_match('/Running (?:Paper|Purpur|Folia)\s+version[^\n]*?\(MC:\s*([^)]+)\)/i', $log, $matches)) {
            $version = trim($matches[1]);
        }

        if (preg_match('/git-(?:Paper|Purpur|Folia)-(\d+)/i', $log, $matches)) {
            $build = $matches[1];
        } elseif (preg_match('/Paper version[^\n]*?build\s+(\d+)/i', $log, $matches)) {
            $build = $matches[1];
        }

        if (preg_match('/Loading Minecraft\s+([0-9][^\s]*)\s+with Fabric Loader\s+([0-9][^\s]*)/i', $log, $matches)) {
            $version = $matches[1];
            $build = $matches[2];
        } elseif (preg_match('/fabricloader\s+([0-9][^\s]*)/i', $log, $matches)) {
            $build ??= $matches[1];
        }

        if (preg_match('/Forge mod loading, version\s+([0-9][^\s,]*),?\s+for MC\s+([0-9][^\s]*)/i', $log, $matches)) {
            $build = $matches[1];
            if ($version === null) {
                $version = $matches[2];
            }
        } elseif (preg_match('/(?:MinecraftForge|Forge)\s+(?:version\s+)?([0-9][^\s,]*)/i', $log, $matches)) {
            $build ??= $matches[1];
        }

        if (preg_match('/\bVelocity\s+([0-9][^\s]*)/i', $log, $matches) && $version === null) {
            $version = $matches[1];
        }
        if (preg_match('/git-Velocity-(\d+)/i', $log, $matches)) {
            $build ??= $matches[1];
        }

        return ['version' => $version, 'build' => $build];
    }

    protected function concrete(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '' || in_array(strtolower($value), ['latest', 'auto', 'snapshot', 'recommended'], true)) {
            return null;
        }

        return $value;
    }

    protected function readFile(Server $server, string $path, int $maxBytes): ?string
    {
        try {
            return $this->repository($server)->setServer($server)->getContent($path, $maxBytes);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function repository(Server $server): WingsFileRepository|ElytraFileRepository|CalagopusFileRepository
    {
        /** @var \Pterodactyl\Models\Node|null $node */
        $node = $server->node;
        $type = $node ? strtolower((string) $node->daemonType) : 'wings';

        return match ($type) {
            'elytra' => $this->elytra,
            'calagopus' => $this->calagopus,
            default => $this->wings,
        };
    }
}
