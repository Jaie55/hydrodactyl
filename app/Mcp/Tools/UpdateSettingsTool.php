<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Contracts\Encryption\Encrypter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Providers\SettingsServiceProvider;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Http\Requests\Admin\Settings\McpSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\BaseSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\MailSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\CaptchaSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\PasskeySettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\AdvancedSettingsFormRequest;

#[Description('Update panel settings for one group. Requires a root administrator.')]
class UpdateSettingsTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private ConfigRepository $config,
        private Encrypter $encrypter,
        private Kernel $kernel,
        private SettingsRepositoryInterface $settings,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $group = (string) $request->get('group');
        $values = $this->normalizeValues((array) $request->get('values', []), $group);

        [$requestClass, $current] = match ($group) {
            'general' => [new BaseSettingsFormRequest(), $this->generalValues()],
            'advanced' => [new AdvancedSettingsFormRequest(), $this->advancedValues()],
            'mcp' => [new McpSettingsFormRequest(), $this->mcpValues()],
            'mail' => [new MailSettingsFormRequest(), $this->mailValues()],
            'captcha' => [new CaptchaSettingsFormRequest(), $this->captchaValues()],
            'passkeys' => [new PasskeySettingsFormRequest(), $this->passkeyValues()],
            default => throw new DisplayException(__('exceptions.mcp.settings_group_invalid')),
        };

        if ($group === 'mail' && $this->config->get('mail.default') !== 'smtp') {
            throw new DisplayException(__('exceptions.admin.mail_smtp_only'));
        }

        $merged = array_merge($current, $values);
        $requestClass->merge($merged);
        $rules = $requestClass->rules();

        $validated = Validator::make($merged, $rules)->validate();

        $store = array_intersect_key($validated, $values);

        if ($group === 'passkeys') {
            $store = $this->normalizePasskeySettings($store);
        }

        if ($group === 'mail' && empty($store['mail:mailers:smtp:password'] ?? null)) {
            unset($store['mail:mailers:smtp:password']);
        }

        foreach ($store as $key => $value) {
            if (in_array($key, SettingsServiceProvider::getEncryptedKeys(), true) && !empty($value)) {
                $value = $this->encrypter->encrypt($value);
            }

            $this->settings->set('settings::' . $key, $value);
        }

        $this->kernel->call('queue:restart');

        return Response::structured([
            'group' => $group,
            'updated' => array_keys($store),
            'status' => 'ok',
        ]);
    }

    /**
     * @param array<int, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function normalizeValues(array $values, string $group): array
    {
        $result = [];

        foreach ($values as $item) {
            if (!is_array($item) || !isset($item['key'])) {
                continue;
            }

            $key = (string) $item['key'];
            $value = $item['value'] ?? null;

            if (is_bool($value) && $group !== 'passkeys') {
                $value = $value ? 'true' : 'false';
            }

            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function generalValues(): array
    {
        return [
            'app:name' => $this->config->get('app.name'),
            'app:locale' => $this->config->get('app.locale'),
            'pterodactyl:auth:2fa_required' => (string) $this->config->get('pterodactyl.auth.2fa_required'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function advancedValues(): array
    {
        return [
            'pterodactyl:guzzle:timeout' => (string) $this->config->get('pterodactyl.guzzle.timeout'),
            'pterodactyl:guzzle:connect_timeout' => (string) $this->config->get('pterodactyl.guzzle.connect_timeout'),
            'pterodactyl:client_features:allocations:enabled' => $this->boolString($this->config->get('pterodactyl.client_features.allocations.enabled')),
            'pterodactyl:client_features:allocations:range_start' => $this->config->get('pterodactyl.client_features.allocations.range_start'),
            'pterodactyl:client_features:allocations:range_end' => $this->config->get('pterodactyl.client_features.allocations.range_end'),
            'pterodactyl:client_features:groups:enabled' => $this->boolString($this->config->get('pterodactyl.client_features.groups.enabled')),
            'pterodactyl:client_features:schedules:per_schedule_task_limit' => (string) $this->config->get('pterodactyl.client_features.schedules.per_schedule_task_limit', 10),
            'pterodactyl:client_features:schedules:stuck_timeout' => (string) $this->config->get('pterodactyl.client_features.schedules.stuck_timeout', 1800),
            'pterodactyl:client_features:resource_history:enabled' => $this->boolString($this->config->get('pterodactyl.client_features.resource_history.enabled', true)),
            'pterodactyl:client_features:resource_history:samples' => (string) $this->config->get('pterodactyl.client_features.resource_history.samples', 20),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mcpValues(): array
    {
        return [
            'pterodactyl:mcp:enabled' => $this->boolString($this->config->get('pterodactyl.mcp.enabled', false)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mailValues(): array
    {
        return [
            'mail:mailers:smtp:host' => $this->config->get('mail.mailers.smtp.host'),
            'mail:mailers:smtp:port' => (string) $this->config->get('mail.mailers.smtp.port'),
            'mail:mailers:smtp:encryption' => $this->config->get('mail.mailers.smtp.encryption'),
            'mail:mailers:smtp:username' => $this->config->get('mail.mailers.smtp.username'),
            'mail:mailers:smtp:password' => $this->config->get('mail.mailers.smtp.password'),
            'mail:from:address' => $this->config->get('mail.from.address'),
            'mail:from:name' => $this->config->get('mail.from.name'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function captchaValues(): array
    {
        return [
            'pterodactyl:captcha:provider' => $this->config->get('pterodactyl.captcha.provider', 'none'),
            'pterodactyl:captcha:turnstile:site_key' => $this->config->get('pterodactyl.captcha.turnstile.site_key', ''),
            'pterodactyl:captcha:turnstile:secret_key' => $this->config->get('pterodactyl.captcha.turnstile.secret_key', ''),
            'pterodactyl:captcha:hcaptcha:site_key' => $this->config->get('pterodactyl.captcha.hcaptcha.site_key', ''),
            'pterodactyl:captcha:hcaptcha:secret_key' => $this->config->get('pterodactyl.captcha.hcaptcha.secret_key', ''),
            'pterodactyl:captcha:recaptcha:site_key' => $this->config->get('pterodactyl.captcha.recaptcha.site_key', ''),
            'pterodactyl:captcha:recaptcha:secret_key' => $this->config->get('pterodactyl.captcha.recaptcha.secret_key', ''),
            'pterodactyl:captcha:cap:site_key' => $this->config->get('pterodactyl.captcha.cap.site_key', ''),
            'pterodactyl:captcha:cap:secret_key' => $this->config->get('pterodactyl.captcha.cap.secret_key', ''),
            'pterodactyl:captcha:cap:server_url' => $this->config->get('pterodactyl.captcha.cap.server_url', ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function passkeyValues(): array
    {
        return [
            'passkeys:enabled' => (bool) $this->config->get('passkeys.enabled', true),
            'passkeys:max_per_user' => max(0, (int) $this->config->get('passkeys.max_per_user', 10)),
            'passkeys:relying_party_id' => (string) $this->config->get('passkeys.relying_party_id', ''),
            'passkeys:allowed_origins' => implode(', ', (array) $this->config->get('passkeys.allowed_origins', [])),
        ];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function normalizePasskeySettings(array $values): array
    {
        if (array_key_exists('passkeys:enabled', $values)) {
            $values['passkeys:enabled'] = filter_var($values['passkeys:enabled'], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        }

        if (array_key_exists('passkeys:max_per_user', $values)) {
            $values['passkeys:max_per_user'] = (string) max(0, (int) $values['passkeys:max_per_user']);
        }

        if (array_key_exists('passkeys:relying_party_id', $values)) {
            $values['passkeys:relying_party_id'] = strtolower(trim((string) $values['passkeys:relying_party_id']));
        }

        if (array_key_exists('passkeys:allowed_origins', $values)) {
            $origins = array_values(array_filter(array_map(
                fn (string $origin): string => rtrim(trim($origin), '/'),
                explode(',', (string) $values['passkeys:allowed_origins']),
            )));

            $values['passkeys:allowed_origins'] = implode(', ', $origins);
        }

        return $values;
    }

    private function boolString(mixed $value): string
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->string()
                ->description('Settings group to update.')
                ->enum(['general', 'advanced', 'mcp', 'mail', 'captcha', 'passkeys'])
                ->required(),
            'values' => $schema->array()
                ->description('Settings to change, as a list of key/value pairs.')
                ->items($schema->object([
                    'key' => $schema->string()->description('Setting key.')->required(),
                    'value' => $schema->union(['string', 'integer', 'number', 'boolean', 'array', 'object', 'null'])
                        ->description('Setting value.')
                        ->required(),
                ]))
                ->min(1)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
