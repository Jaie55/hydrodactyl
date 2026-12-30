<?php

namespace Pterodactyl\Services\Software;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Jobs\Server\ApplyEggChangeJob;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerOperation;
use Pterodactyl\Models\User;
use Pterodactyl\Services\ServerOperations\ServerOperationService;
use Pterodactyl\Services\ServerOperations\ServerStateValidationService;
use Pterodactyl\Services\Servers\StartupModificationService;

class SoftwareUpdateService
{
    public function __construct(
        private SoftwareSourceResolver $resolver,
        private SoftwareProviderRegistry $providers,
        private SoftwareInstalledVersionDetector $detector,
        private SoftwareChannelResolver $channels,
        private ServerOperationService $operations,
        private ServerStateValidationService $stateValidation,
        private StartupModificationService $startup,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function status(Server $server, bool $refresh = false): array
    {
        $evaluation = $this->evaluate($server, $refresh);
        $channel = $evaluation['result']['channel']
            ?? $this->channels->resolve($evaluation['source'], $evaluation['variables']);

        return $this->publicStatus($server, $evaluation['result'], $channel);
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
        $channel = $evaluation['result']['channel']
            ?? $this->channels->resolve($evaluation['source'], $evaluation['variables']);

        $server->forceFill(['software_update_dismissed_key' => $key])->save();

        return $this->publicStatus($server->fresh(), $evaluation['result'], $channel);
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
        $result = $evaluation['result'];
        if (($result['can_apply'] ?? true) === false) {
            throw ValidationException::withMessages([
                'software' => [
                    is_string($result['message'] ?? null) && $result['message'] !== ''
                        ? $result['message']
                        : __('ui.server.software.update.image_unavailable', [
                            'version' => is_scalar($result['latest_version'] ?? null) ? (string) $result['latest_version'] : '',
                        ]),
                ],
            ]);
        }

        $environment = $this->environmentForUpdate($server, $result['variables']);
        $targetImage = is_string($result['target_image'] ?? null) && $result['target_image'] !== ''
            ? $result['target_image']
            : null;

        $this->authorizeChange($server, $user, $environment, $shouldBackup);
        if ($shouldBackup && (int) $server->backup_limit === 0) {
            $shouldBackup = false;
        }

        return $this->queueReinstall(
            $server,
            $user,
            $environment,
            $shouldBackup,
            [
                'software_update' => true,
                'provider' => $result['provider'],
                'strategy' => $evaluation['source']['update_strategy'] ?? 'reinstall',
                'target_image' => $targetImage,
                'egg_id' => $server->egg_id,
                'variables' => array_keys($result['variables']),
            ],
            __('ui.server.software.update.operation_queued'),
            $targetImage,
        );
    }

    /**
     * Switch a server to another version channel (stable/snapshot/experimental)
     * by changing its version variable and reinstalling the same egg.
     *
     * @return array{message: string, operation_id: string, status: string}
     */
    public function changeChannel(Server $server, User $user, string $channelValue, bool $shouldBackup = false): array
    {
        if ($server->software_enabled === false) {
            throw new AuthorizationException(__('ui.server.software.overview.disabled_by_admin'));
        }

        $this->stateValidation->validateCanAcceptOperation($server, 'software_update');

        $evaluation = $this->evaluate($server);
        $channel = $evaluation['result']['channel']
            ?? $this->channels->resolve($evaluation['source'], $evaluation['variables']);
        if ($channel === null) {
            throw ValidationException::withMessages([
                'channel' => [__('ui.server.software.channel.unsupported')],
            ]);
        }

        $option = $this->channels->option($channel, $channelValue);
        if ($option === null) {
            throw ValidationException::withMessages([
                'channel' => [__('ui.server.software.channel.invalid')],
            ]);
        }

        $channelVariables = is_array($option['variables'] ?? null) && $option['variables'] !== []
            ? $option['variables']
            : [$channel['variable'] => $option['value']];
        $environment = $this->environmentForUpdate($server, $channelVariables);
        $targetEvaluation = $this->evaluate($server, false, $channelVariables);
        $targetResult = $targetEvaluation['result'];

        if ($this->matchesInstalledVersion($targetResult)) {
            $this->authorizeChange($server, $user, $environment, false);
            if ($server->software_update_dismissed_key !== null) {
                $server->forceFill(['software_update_dismissed_key' => null])->save();
            }
            $this->startup->setUserLevel(User::USER_LEVEL_ADMIN)->handle($server, [
                'environment' => $environment,
            ]);

            return [
                'message' => __('ui.server.software.channel.updated_no_reinstall'),
                'operation_id' => null,
                'status' => 'completed',
                'reinstalled' => false,
            ];
        }

        $this->authorizeChange($server, $user, $environment, $shouldBackup);
        if ($shouldBackup && (int) $server->backup_limit === 0) {
            $shouldBackup = false;
        }

        return $this->queueReinstall(
            $server,
            $user,
            $environment,
            $shouldBackup,
            [
                'software_update' => true,
                'software_channel' => true,
                'channel' => $option['value'],
                'provider' => $evaluation['source']['provider'],
                'strategy' => $evaluation['source']['update_strategy'] ?? 'reinstall',
                'egg_id' => $server->egg_id,
                'variables' => array_keys($channelVariables),
            ],
            __('ui.server.software.channel.queued'),
        );
    }

    /**
     * @param array<string, string> $environment
     */
    protected function authorizeChange(Server $server, User $user, array $environment, bool $shouldBackup): void
    {
        if (!$user->can(Permission::ACTION_SETTINGS_REINSTALL, $server)) {
            throw new AuthorizationException();
        }
        if (!empty($environment) && !$user->can(Permission::ACTION_STARTUP_UPDATE, $server)) {
            throw new AuthorizationException();
        }
        if ($shouldBackup && !$user->can(Permission::ACTION_BACKUP_CREATE, $server)) {
            throw new AuthorizationException();
        }
    }

    /**
     * @param array<string, string> $environment
     * @param array<string, mixed> $metadata
     *
     * @return array{message: string, operation_id: string, status: string}
     */
    protected function queueReinstall(
        Server $server,
        User $user,
        array $environment,
        bool $shouldBackup,
        array $metadata,
        string $message,
        ?string $dockerImage = null,
    ): array {
        $server->loadMissing('egg');
        /** @var \Pterodactyl\Models\Egg $egg */
        $egg = $server->egg;

        if ($server->software_update_dismissed_key !== null) {
            $server->forceFill(['software_update_dismissed_key' => null])->save();
        }

        $operation = $this->operations->createOperation(
            $server,
            $user,
            ServerOperation::TYPE_EGG_CHANGE,
            $metadata,
            __('exceptions.server_operations.operation_queued'),
        );

        try {
            ApplyEggChangeJob::dispatch(
                $server,
                $user,
                $egg->id,
                $egg->nest_id,
                $dockerImage ?: $server->image,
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
            'message' => $message,
            'operation_id' => $operation->operation_id,
            'status' => 'pending',
        ];
    }

    /**
     * @param array<string, string> $variableOverrides
     *
     * @return array{source: array<string, mixed>, variables: array<string, string>, result: array<string, mixed>}
     */
    protected function evaluate(Server $server, bool $refresh = false, array $variableOverrides = []): array
    {
        $server->loadMissing(['egg.variables', 'node']);

        /** @var \Pterodactyl\Models\Egg $egg */
        $egg = $server->egg;
        $variables = array_merge($this->serverVariables($server), $variableOverrides);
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
     * Whether the currently installed version/build already matches the target
     * returned for the evaluated channel, so a reinstall can be skipped.
     *
     * @param array<string, mixed> $result
     */
    protected function matchesInstalledVersion(array $result): bool
    {
        $installedVersion = is_scalar($result['installed_version'] ?? null)
            ? trim((string) $result['installed_version'])
            : '';
        $targetVersion = is_scalar($result['latest_version'] ?? null)
            ? trim((string) $result['latest_version'])
            : '';
        if ($installedVersion === '' || $targetVersion === '') {
            return false;
        }
        if (strcasecmp($installedVersion, $targetVersion) !== 0) {
            return false;
        }

        $installedBuild = is_scalar($result['installed_build'] ?? null)
            ? trim((string) $result['installed_build'])
            : '';
        $targetBuild = is_scalar($result['latest_build'] ?? null)
            ? trim((string) $result['latest_build'])
            : '';
        if ($targetBuild !== '' && strcasecmp($installedBuild, $targetBuild) !== 0) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    protected function publicStatus(Server $server, array $result, ?array $channel = null): array
    {
        $result['dismissed'] = is_string($server->software_update_dismissed_key)
            && $server->software_update_dismissed_key === $this->dismissalKey($result);
        $result['channel'] = $channel;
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
            /** @var \Pterodactyl\Models\EggVariable $variable */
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
            if (!is_scalar($value)) {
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
