<?php

namespace Pterodactyl\Services\Software;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Jobs\Server\ApplyEggChangeJob;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerOperation;
use Pterodactyl\Models\User;
use Pterodactyl\Services\ServerOperations\ServerOperationService;
use Pterodactyl\Services\ServerOperations\ServerStateValidationService;

class SoftwareUpdateService
{
    public function __construct(
        private SoftwareSourceResolver $resolver,
        private SoftwareProviderRegistry $providers,
        private SoftwareInstalledVersionDetector $detector,
        private ServerOperationService $operations,
        private ServerStateValidationService $stateValidation,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function status(Server $server, bool $refresh = false): array
    {
        return $this->publicStatus($server, $this->evaluate($server, $refresh)['result']);
    }

    /**
     * Dismiss the current available update so the navigation dot disappears
     * until a newer version/build is detected.
     *
     * @return array<string, mixed>
     */
    public function dismiss(Server $server): array
    {
        $evaluation = $this->evaluate($server);
        $key = $this->dismissalKey($evaluation['result']);

        $server->forceFill(['software_update_dismissed_key' => $key])->save();

        return $this->publicStatus($server->fresh(), $evaluation['result']);
    }

    /**
     * Queue the update by reusing the existing software-change job with the
     * same egg, preserving the current docker image, startup command, files
     * and non-version variables.
     *
     * @return array{message: string, operation_id: string, status: string}
     */
    public function update(Server $server, User $user, bool $shouldBackup = false): array
    {
        $this->stateValidation->validateCanAcceptOperation($server, 'software_update');

        $evaluation = $this->evaluate($server);
        /** @var \Pterodactyl\Models\Egg $egg */
        $egg = $server->egg;
        $environment = $this->environmentForUpdate($server, $evaluation['result']['variables']);

        if (!$user->can(Permission::ACTION_SETTINGS_REINSTALL, $server)) {
            throw new AuthorizationException();
        }
        if (!empty($environment) && !$user->can(Permission::ACTION_STARTUP_UPDATE, $server)) {
            throw new AuthorizationException();
        }
        if ($shouldBackup && !$user->can(Permission::ACTION_BACKUP_CREATE, $server)) {
            throw new AuthorizationException();
        }
        if ($shouldBackup && (int) $server->backup_limit === 0) {
            $shouldBackup = false;
        }

        if ($server->software_update_dismissed_key !== null) {
            $server->forceFill(['software_update_dismissed_key' => null])->save();
        }

        $operation = $this->operations->createOperation(
            $server,
            $user,
            ServerOperation::TYPE_EGG_CHANGE,
            [
                'software_update' => true,
                'provider' => $evaluation['result']['provider'],
                'egg_id' => $egg->id,
                'variables' => array_keys($evaluation['result']['variables']),
            ],
            __('exceptions.server_operations.operation_queued'),
        );

        try {
            ApplyEggChangeJob::dispatch(
                $server,
                $user,
                $egg->id,
                $egg->nest_id,
                $server->image,
                $server->startup ?: $egg->startup,
                $environment,
                $shouldBackup,
                false,
                $operation->operation_id,
            );
        } catch (\Throwable $e) {
            $operation->delete();

            Log::error('Failed to dispatch software update job', [
                'server_id' => $server->id,
                'operation_id' => $operation->operation_id,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(__('exceptions.server_operations.queue_failed'));
        }

        return [
            'message' => __('ui.server.software.update.operation_queued'),
            'operation_id' => $operation->operation_id,
            'status' => 'pending',
        ];
    }

    /**
     * @return array{source: array<string, mixed>, variables: array<string, string>, result: array<string, mixed>}
     */
    protected function evaluate(Server $server, bool $refresh = false): array
    {
        $server->loadMissing(['egg.variables', 'node']);

        /** @var \Pterodactyl\Models\Egg $egg */
        $egg = $server->egg;
        $variables = $this->serverVariables($server);
        $source = $this->resolver->resolve($egg, $variables);
        $provider = $this->providers->for($source['provider']);

        if ($refresh && method_exists($provider, 'fresh')) {
            $provider->fresh();
        }

        try {
            $result = $provider->check($egg, $server, $source, $variables, $this->detector);
        } catch (\Throwable $e) {
            Log::warning('Software update check failed', [
                'server_id' => $server->id,
                'provider' => $source['provider'],
                'error' => $e->getMessage(),
            ]);

            $result = [
                'provider' => $source['provider'],
                'label' => $source['label'],
                'installed_version' => null,
                'installed_build' => null,
                'latest_version' => null,
                'latest_build' => null,
                'update_available' => null,
                'can_update' => true,
                'message' => __('ui.server.software.update.check_failed'),
                'variables' => [],
            ];
        }

        $result = array_merge([
            'provider' => $source['provider'],
            'label' => $source['label'],
            'installed_version' => null,
            'installed_build' => null,
            'latest_version' => null,
            'latest_build' => null,
            'update_available' => null,
            'can_update' => true,
            'message' => null,
            'variables' => [],
        ], $result);

        if (!is_array($result['variables'])) {
            $result['variables'] = [];
        }

        return [
            'source' => $source,
            'variables' => $variables,
            'result' => $result,
        ];
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    protected function publicStatus(Server $server, array $result): array
    {
        $result['dismissed'] = is_string($server->software_update_dismissed_key)
            && $server->software_update_dismissed_key === $this->dismissalKey($result);
        unset($result['variables']);
        $result['checked_at'] = now()->toIso8601String();

        return $result;
    }

    /**
     * Identify the concrete update that is being dismissed. When the provider
     * has no version/build (Steam or generic eggs), fall back to the detected
     * installed state so the key changes after the server is updated.
     *
     * @param array<string, mixed> $result
     */
    protected function dismissalKey(array $result): string
    {
        $latestVersion = is_scalar($result['latest_version'] ?? null)
            ? trim((string) $result['latest_version'])
            : '';
        $latestBuild = is_scalar($result['latest_build'] ?? null)
            ? trim((string) $result['latest_build'])
            : '';

        if ($latestVersion !== '' || $latestBuild !== '') {
            return 'latest:' . $latestVersion . '|' . $latestBuild;
        }

        $installedVersion = is_scalar($result['installed_version'] ?? null)
            ? trim((string) $result['installed_version'])
            : '';
        $installedBuild = is_scalar($result['installed_build'] ?? null)
            ? trim((string) $result['installed_build'])
            : '';

        return (string) ($result['provider'] ?? 'generic') . ':' . $installedVersion . '|' . $installedBuild;
    }

    /**
     * @return array<string, string>
     */
    protected function serverVariables(Server $server): array
    {
        $variables = [];
        foreach ($server->variables()->get() as $variable) {
            $value = $variable->server_value ?? $variable->default_value ?? '';
            $variables[$variable->env_variable] = (string) $value;
        }

        return $variables;
    }

    /**
     * @param array<string, mixed> $providerVariables
     *
     * @return array<string, string>
     */
    protected function environmentForUpdate(Server $server, array $providerVariables): array
    {
        $environment = $this->serverVariables($server);

        foreach ($providerVariables as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }
            if (!array_key_exists($key, $environment)) {
                continue;
            }
            $environment[$key] = (string) $value;
        }

        return $environment;
    }
}
