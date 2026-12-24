<?php

namespace Pterodactyl\Services\Software;

use Pterodactyl\Models\Egg;

/**
 * Infers where a server egg downloads its software from by reading the egg
 * definition itself (install script, variables and name). There is no manual
 * per-egg configuration: every egg is resolved on demand, so imported and
 * newly created eggs are handled too.
 */
class SoftwareSourceResolver
{
    /**
     * @param array<string, string> $serverVariables
     *
     * @return array{
     *     provider: string,
     *     label: string,
     *     project: string|null,
     *     repo: string|null,
     *     app_id: int|null,
     *     variables: array{version: string|null, build: string|null, build_type: string|null}
     * }
     */
    public function resolve(Egg $egg, array $serverVariables = []): array
    {
        $egg->loadMissing('variables');

        $script = (string) ($egg->copy_script_install ?? $egg->script_install ?? '');
        $scriptLower = strtolower($script);
        $name = trim((string) $egg->name);
        $defaults = $egg->variables->pluck('default_value', 'env_variable')->all();
        $merged = array_merge($defaults, $serverVariables);
        $present = array_keys($defaults);

        if ($this->looksLikeSteam($scriptLower, $defaults)) {
            $appId = $this->detectSteamAppId($script, $defaults, $merged);

            return $this->source('steam', $name, [
                'app_id' => $appId,
                'variables' => [
                    'version' => null,
                    'build' => null,
                    'build_type' => null,
                    'app_id' => $this->firstPresent($present, ['SRCDS_APPID', 'STEAMCMD_APPID', 'APPID']),
                ],
            ]);
        }

        if (str_contains($scriptLower, 'fill.papermc.io') || str_contains($scriptLower, 'api.papermc.io')) {
            $project = $this->detectPaperProject($script, $name);
            $versionCandidates = in_array($project, ['velocity', 'waterfall', 'travertine'], true)
                ? ['VELOCITY_VERSION', 'MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']
                : ['MINECRAFT_VERSION', 'MC_VERSION', 'VANILLA_VERSION', 'VERSION'];

            return $this->source('papermc', $name, [
                'label' => $project === 'velocity' ? 'Velocity' : ucfirst($project),
                'project' => $project,
                'variables' => [
                    'version' => $this->firstPresent($present, $versionCandidates),
                    'build' => $this->firstPresent($present, ['BUILD_NUMBER', 'BUILD']),
                    'build_type' => null,
                ],
            ]);
        }

        if (str_contains($scriptLower, 'purpurmc.org')) {
            return $this->source('purpur', $name, [
                'project' => 'purpur',
                'variables' => [
                    'version' => $this->firstPresent($present, ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']),
                    'build' => $this->firstPresent($present, ['BUILD_NUMBER', 'BUILD']),
                    'build_type' => null,
                ],
            ]);
        }

        if (str_contains($scriptLower, 'meta.fabricmc.net') || str_contains($scriptLower, 'maven.fabricmc.net')) {
            return $this->source('fabric', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']),
                    'build' => $this->firstPresent($present, ['FABRIC_LOADER_VERSION', 'LOADER_VERSION', 'FABRIC_VERSION']),
                    'build_type' => null,
                ],
            ]);
        }

        if (str_contains($scriptLower, 'quiltmc.org') || isset($defaults['QUILT_VERSION'])) {
            return $this->source('quilt', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']),
                    'build' => $this->firstPresent($present, ['QUILT_LOADER_VERSION', 'LOADER_VERSION', 'QUILT_VERSION']),
                    'build_type' => null,
                ],
            ]);
        }

        if (str_contains($scriptLower, 'neoforged') || isset($defaults['NEOFORGE_VERSION'])) {
            return $this->source('neoforge', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['MC_VERSION', 'MINECRAFT_VERSION']),
                    'build' => $this->firstPresent($present, ['NEOFORGE_VERSION']),
                    'build_type' => null,
                ],
            ]);
        }

        if (
            str_contains($scriptLower, 'minecraftforge.net')
            || str_contains($scriptLower, 'files.minecraftforge.net')
        ) {
            return $this->source('forge', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['MC_VERSION', 'MINECRAFT_VERSION']),
                    'build' => $this->firstPresent($present, ['FORGE_VERSION']),
                    'build_type' => $this->firstPresent($present, ['BUILD_TYPE']),
                ],
            ]);
        }

        if (
            str_contains($scriptLower, 'launchermeta.mojang.com')
            || str_contains($scriptLower, 'piston-meta.mojang.com')
        ) {
            return $this->source('vanilla', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['VANILLA_VERSION', 'MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']),
                    'build' => null,
                    'build_type' => null,
                ],
            ]);
        }

        $repo = $this->detectGithubRepo($script, $merged, $defaults);
        if ($repo !== null || str_contains($scriptLower, 'github.com') || isset($defaults['GITHUB_PACKAGE']) || isset($defaults['GIT_ADDRESS'])) {
            return $this->source('github', $name, [
                'repo' => $repo,
                'variables' => [
                    'version' => $this->firstPresent($present, ['VERSION', 'GITHUB_VERSION', 'RELEASE_VERSION', 'TAG']),
                    'build' => null,
                    'build_type' => null,
                ],
            ]);
        }

        return $this->source('generic', $name);
    }

    /**
     * @return array{
     *     provider: string,
     *     label: string,
     *     project: string|null,
     *     repo: string|null,
     *     app_id: int|null,
     *     variables: array{version: string|null, build: string|null, build_type: string|null, app_id: string|null}
     * }
     */
    protected function source(string $provider, string $label, array $extra = []): array
    {
        return array_replace([
            'provider' => $provider,
            'label' => $label,
            'project' => null,
            'repo' => null,
            'app_id' => null,
            'variables' => [
                'version' => null,
                'build' => null,
                'build_type' => null,
                'app_id' => null,
            ],
        ], $extra);
    }

    /**
     * @param array<int, string> $present
     * @param array<int, string> $candidates
     */
    protected function firstPresent(array $present, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $present, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $defaults
     */
    protected function looksLikeSteam(string $scriptLower, array $defaults): bool
    {
        return str_contains($scriptLower, 'steamcmd')
            || array_key_exists('SRCDS_APPID', $defaults)
            || array_key_exists('STEAMCMD_APPID', $defaults);
    }

    /**
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $variables
     */
    protected function detectSteamAppId(string $script, array $defaults, array $variables): ?int
    {
        foreach (['SRCDS_APPID', 'STEAMCMD_APPID', 'APPID'] as $key) {
            $value = trim((string) ($variables[$key] ?? $defaults[$key] ?? ''));
            if (ctype_digit($value)) {
                return (int) $value;
            }
        }

        if (preg_match('/\bSRCDS_APPID\s*=\s*["\']?(\d+)/i', $script, $matches)) {
            return (int) $matches[1];
        }
        if (preg_match('/\+app_update\s+["\']?(\d+)/i', $script, $matches)) {
            return (int) $matches[1];
        }
        if (preg_match('/app_update\s+["\']?(\d+)/i', $script, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    protected function detectPaperProject(string $script, string $eggName): string
    {
        if (preg_match('/\bPROJECT\s*=\s*["\']?([A-Za-z0-9_-]+)/i', $script, $matches)) {
            return strtolower($matches[1]);
        }

        $name = strtolower($eggName);
        foreach (['paper', 'folia', 'velocity', 'waterfall', 'travertine'] as $project) {
            if (str_contains($name, $project)) {
                return $project;
            }
        }

        return 'paper';
    }

    /**
     * @param array<string, mixed> $variables
     * @param array<string, mixed> $defaults
     */
    protected function detectGithubRepo(string $script, array $variables, array $defaults): ?string
    {
        foreach (['GITHUB_PACKAGE', 'GITHUB_REPO', 'GIT_REPO'] as $key) {
            $value = trim((string) ($variables[$key] ?? $defaults[$key] ?? ''));
            if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $value)) {
                return $value;
            }
        }

        $git = trim((string) ($variables['GIT_ADDRESS'] ?? $defaults['GIT_ADDRESS'] ?? ''));
        if ($git !== '' && preg_match('#github\.com[/:]([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)(?:\.git)?#i', $git, $matches)) {
            return preg_replace('/\.git$/i', '', $matches[1]);
        }

        if (preg_match_all('#https?://(?:www\.)?github\.com/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)#i', $script, $matches)) {
            foreach ($matches[1] as $candidate) {
                if (!str_starts_with(strtolower($candidate), 'pterodactyl/')) {
                    return rtrim($candidate, '.');
                }
            }
        }

        return null;
    }
}
