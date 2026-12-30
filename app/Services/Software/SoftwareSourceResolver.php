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
     *     update_strategy: string,
     *     variables: array{version: string|null, build: string|null, build_type: string|null}
     * }
     */
    public function resolve(Egg $egg, array $serverVariables = []): array
    {
        $egg->loadMissing('variables');

        $script = (string) ($egg->copy_script_install ?? $egg->script_install ?? '');
        $script = preg_replace('/^[ \t]*#.*$/m', '', $script) ?? $script;
        $scriptLower = strtolower($script);
        $name = trim((string) $egg->name);
        $defaults = $egg->variables->pluck('default_value', 'env_variable')->all();
        $merged = array_merge($defaults, $serverVariables);
        $present = array_keys($defaults);

        $explicitProvider = strtolower(trim((string) ($merged['SOFTWARE_PROVIDER'] ?? '')));
        $explicitRepo = trim((string) ($merged['SOFTWARE_REPO'] ?? ''));
        $explicitStrategy = strtolower(trim((string) ($merged['SOFTWARE_UPDATE_STRATEGY'] ?? '')));
        if ($explicitProvider === '' && $explicitRepo !== '') {
            $explicitProvider = 'github';
        }
        if ($explicitProvider !== '') {
            $hasVersionVariable = array_key_exists('SOFTWARE_VERSION', $defaults)
                || array_key_exists('SOFTWARE_VERSION', $serverVariables);

            return $this->source($explicitProvider, $name, [
                'repo' => $explicitProvider === 'github' ? $this->extractGithubRepo($explicitRepo) : null,
                'update_strategy' => $explicitStrategy === 'image' ? 'image' : 'reinstall',
                'variables' => [
                    'version' => $hasVersionVariable ? 'SOFTWARE_VERSION' : null,
                    'build' => null,
                    'build_type' => null,
                ],
            ]);
        }

        if ($this->looksLikeSteam($scriptLower, $defaults)) {
            $appId = $this->detectSteamAppId($script, $defaults, $merged);

            return $this->source('steam', $name, [
                'app_id' => $appId,
                'variables' => [
                    'version' => null,
                    'build' => null,
                    'build_type' => null,
                    'app_id' => $this->firstPresent($present, ['SRCDS_APPID', 'STEAMCMD_APPID', 'APPID']),
                    'branch' => $this->firstPresent($present, ['SRCDS_BETAID', 'STEAMCMD_BETAID', 'BETAID']),
                ],
            ]);
        }

        if (
            str_contains($scriptLower, 'fill.papermc.io')
            || str_contains($scriptLower, 'api.papermc.io')
            || str_contains($scriptLower, 'papermc.io/api/')
        ) {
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
                    'build_type' => $this->firstPresent($present, ['BUILD_TYPE']),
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

        if (str_contains($scriptLower, 'factorio.com/api/latest-releases')) {
            return $this->source('factorio', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['FACTORIO_VERSION', 'VERSION']),
                    'build' => null,
                    'build_type' => null,
                ],
            ]);
        }

        if (str_contains($scriptLower, 'cdn.alt-mp.com/server/')) {
            return $this->source('altv', $name);
        }

        if (str_contains($scriptLower, 'teamspeak.com/versions/server.json')) {
            return $this->source('teamspeak', $name, [
                'variables' => [
                    'version' => $this->firstPresent($present, ['TS_VERSION', 'VERSION']),
                    'build' => null,
                    'build_type' => null,
                ],
            ]);
        }

        $repo = $this->detectGithubRepo($script, $merged, $defaults);
        $hasGithubConfig = false;
        foreach (['GITHUB_PACKAGE', 'GIT_ADDRESS', 'GIT_REPO'] as $key) {
            if (array_key_exists($key, $merged) && trim((string) ($merged[$key] ?? '')) !== '') {
                $hasGithubConfig = true;
                break;
            }
        }
        if ($repo !== null || $hasGithubConfig) {
            return $this->source('github', $name, [
                'repo' => $repo,
                'variables' => [
                    'version' => $this->detectGithubVersionVariable($present, $defaults, $script),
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
     *     update_strategy: string,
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
            'update_strategy' => 'reinstall',
            'variables' => [
                'version' => null,
                'build' => null,
                'build_type' => null,
                'app_id' => null,
                'branch' => null,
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
        if (array_key_exists('GIT_ADDRESS', $defaults) || array_key_exists('GIT_ADDRESS', $variables)) {
            $git = trim((string) ($variables['GIT_ADDRESS'] ?? $defaults['GIT_ADDRESS'] ?? ''));
            $repo = $this->extractGithubRepo($git);
            if ($repo !== null) {
                return $repo;
            }
        }

        $packageKeys = ['GITHUB_PACKAGE', 'GITHUB_REPO', 'GIT_REPO', 'REPOSITORY'];
        foreach ($packageKeys as $key) {
            if (!array_key_exists($key, $defaults) && !array_key_exists($key, $variables)) {
                continue;
            }
            $repo = $this->extractGithubRepo(trim((string) ($variables[$key] ?? $defaults[$key] ?? '')));
            if ($repo !== null) {
                return $repo;
            }
        }

        foreach (array_keys($defaults + $variables) as $key) {
            if (in_array($key, $packageKeys, true) || strcasecmp((string) $key, 'GIT_ADDRESS') === 0) {
                continue;
            }
            if (!preg_match('/(?:PACKAGE|REPO|REPOSITORY)$/i', (string) $key)) {
                continue;
            }
            $repo = $this->extractGithubRepo(trim((string) ($variables[$key] ?? $defaults[$key] ?? '')));
            if ($repo !== null) {
                return $repo;
            }
        }

        $assignments = $this->scriptAssignments($script);
        foreach ($assignments as $key => $value) {
            if (!preg_match('/PACKAGE|REPO|GIT_ADDRESS/i', $key)) {
                continue;
            }
            $repo = $this->extractGithubRepo($value);
            if ($repo !== null) {
                return $repo;
            }
        }

        $expanded = $this->expandScriptVariables($script, array_merge($defaults, $variables, $assignments));
        $repos = [];
        if (preg_match_all('#api\.github\.com/repos/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)#i', $expanded, $matches)) {
            $repos = array_merge($repos, $matches[1]);
        }
        if (preg_match_all('#(?<!api\.)github\.com/(?!repos/)([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)#i', $expanded, $matches)) {
            $repos = array_merge($repos, $matches[1]);
        }

        foreach ($repos as $candidate) {
            $repo = $this->normalizeGithubRepo($candidate);
            if ($repo !== null && !$this->isHelperGithubRepo($repo)) {
                return $repo;
            }
        }

        return null;
    }

    protected function extractGithubRepo(string $value): ?string
    {
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($value === '') {
            return null;
        }

        if (preg_match('#(?:api\.)?github\.com/(?:repos/)?([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)#i', $value, $matches)) {
            $value = $matches[1];
        }

        return $this->normalizeGithubRepo($value);
    }

    protected function normalizeGithubRepo(string $repo): ?string
    {
        $repo = trim($repo, " \t\n\r\0\x0B\"'");
        $repo = preg_replace('/\.git$/i', '', $repo) ?? $repo;
        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            return null;
        }
        $segments = explode('/', $repo, 2);
        if (in_array($segments[0], ['.', '..'], true) || in_array($segments[1], ['.', '..'], true)) {
            return null;
        }

        return $repo;
    }

    protected function isHelperGithubRepo(string $repo): bool
    {
        $repo = strtolower($repo);
        foreach ([
            'pterodactyl/',
            'ptero-eggs/',
            'parkervcp/eggs',
            'sigma-production/ptero-eggs',
            'citizenfx/cfx-server-data',
            'freedoom/freedoom',
            'adoptium/',
            'futrime/lip',
            'yt-dlp/yt-dlp',
            'powernukkitx/pnx-cli',
            'pmmp/php-binaries',
            'pdemonaco/factorio-mod-updater',
        ] as $prefix) {
            if (str_starts_with($repo, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    protected function scriptAssignments(string $script): array
    {
        $assignments = [];
        if (preg_match_all('/^[ \t]*(?:export[ \t]+)?([A-Za-z_][A-Za-z0-9_]*)[ \t]*=[ \t]*([^\n]*)$/m', $script, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = trim($match[2]);
                if ($value === '' || preg_match('/[`;]|\$\(/', $value)) {
                    continue;
                }
                $value = trim($value, " \t\"'");
                if ($value !== '' && !str_contains($value, ' ')) {
                    $assignments[$match[1]] = $value;
                }
            }
        }

        return $assignments;
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function expandScriptVariables(string $script, array $context): string
    {
        $replacements = [];
        foreach ($context as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $stringValue = trim((string) $value, " \t\n\r\0\x0B\"'");
            if ($stringValue === '') {
                continue;
            }
            $replacements[$key] = $stringValue;
        }
        uksort($replacements, static fn ($a, $b) => strlen($b) <=> strlen($a));

        foreach ($replacements as $key => $value) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $key)) {
                continue;
            }
            $script = preg_replace('/\$\{' . preg_quote((string) $key, '/') . '\}/', $value, $script) ?? $script;
            $script = preg_replace('/\$' . preg_quote((string) $key, '/') . '\b/', $value, $script) ?? $script;
        }

        return $script;
    }

    /**
     * @param array<int, string> $present
     * @param array<string, mixed> $defaults
     */
    protected function detectGithubVersionVariable(array $present, array $defaults, string $script): ?string
    {
        foreach ([
            'VERSION',
            'GITHUB_VERSION',
            'RELEASE_VERSION',
            'TAG',
            'TAG_VERSION',
            'TSHOCK_VERSION',
            'TS_VERSION',
            'SIT_VERSION',
            'GRAFANA_VERSION',
            'LOKI_VERSION',
            'PROMETHEUS_VERSION',
            'RABBITMQ_VERSION',
            'LMP_VERSION',
            'BDS_VERSION',
            'SRB2_VERSION',
        ] as $candidate) {
            if (in_array($candidate, $present, true)) {
                return $candidate;
            }
        }

        $scores = [];
        foreach ($present as $key) {
            if (!preg_match('/(?:^|_)(?:VERSION|TAG)$/i', $key) || stripos($key, 'PLAYER_VERSION') !== false) {
                continue;
            }
            if (!preg_match('/\$' . preg_quote($key, '/') . '\b|\$\{' . preg_quote($key, '/') . '\}/', $script)) {
                continue;
            }
            $default = strtolower(trim((string) ($defaults[$key] ?? '')));
            $score = 0;
            if (str_ends_with(strtoupper($key), '_VERSION')) {
                $score += 2;
            }
            if ($default === 'latest' || $default === '') {
                $score += 5;
            } elseif (preg_match('/^v?\d/', $default)) {
                $score += 3;
            }
            $scores[$key] = $score;
        }

        if ($scores === []) {
            return null;
        }
        arsort($scores);

        return (string) array_key_first($scores);
    }
}
