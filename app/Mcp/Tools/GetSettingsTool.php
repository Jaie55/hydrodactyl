<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

#[Description('Read the panel settings. Requires a root administrator. Secrets are never returned.')]
#[IsReadOnly]
class GetSettingsTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private ConfigRepository $config,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        return Response::structured([
            'general' => [
                'app:name' => $this->config->get('app.name'),
                'app:locale' => $this->config->get('app.locale'),
                'pterodactyl:auth:2fa_required' => (int) $this->config->get('pterodactyl.auth.2fa_required'),
            ],
            'advanced' => [
                'pterodactyl:guzzle:timeout' => (int) $this->config->get('pterodactyl.guzzle.timeout'),
                'pterodactyl:guzzle:connect_timeout' => (int) $this->config->get('pterodactyl.guzzle.connect_timeout'),
                'pterodactyl:client_features:allocations:enabled' => (bool) $this->config->get('pterodactyl.client_features.allocations.enabled'),
                'pterodactyl:client_features:allocations:range_start' => $this->config->get('pterodactyl.client_features.allocations.range_start'),
                'pterodactyl:client_features:allocations:range_end' => $this->config->get('pterodactyl.client_features.allocations.range_end'),
                'pterodactyl:client_features:groups:enabled' => (bool) $this->config->get('pterodactyl.client_features.groups.enabled'),
                'pterodactyl:client_features:schedules:per_schedule_task_limit' => (int) $this->config->get('pterodactyl.client_features.schedules.per_schedule_task_limit', 10),
                'pterodactyl:client_features:schedules:stuck_timeout' => (int) $this->config->get('pterodactyl.client_features.schedules.stuck_timeout', 1800),
                'pterodactyl:client_features:resource_history:enabled' => (bool) $this->config->get('pterodactyl.client_features.resource_history.enabled', true),
                'pterodactyl:client_features:resource_history:samples' => (int) $this->config->get('pterodactyl.client_features.resource_history.samples', 20),
            ],
            'mcp' => [
                'pterodactyl:mcp:enabled' => (bool) $this->config->get('pterodactyl.mcp.enabled', false),
            ],
            'mail' => [
                'enabled' => $this->config->get('mail.default') === 'smtp',
                'mail:mailers:smtp:host' => $this->config->get('mail.mailers.smtp.host'),
                'mail:mailers:smtp:port' => (int) $this->config->get('mail.mailers.smtp.port'),
                'mail:mailers:smtp:encryption' => $this->config->get('mail.mailers.smtp.encryption'),
                'mail:mailers:smtp:username' => $this->config->get('mail.mailers.smtp.username'),
                'mail:mailers:smtp:password_set' => filled($this->config->get('mail.mailers.smtp.password')),
                'mail:from:address' => $this->config->get('mail.from.address'),
                'mail:from:name' => $this->config->get('mail.from.name'),
            ],
            'captcha' => [
                'pterodactyl:captcha:provider' => $this->config->get('pterodactyl.captcha.provider', 'none'),
                'pterodactyl:captcha:turnstile:site_key' => $this->config->get('pterodactyl.captcha.turnstile.site_key', ''),
                'pterodactyl:captcha:turnstile:secret_key_set' => filled($this->config->get('pterodactyl.captcha.turnstile.secret_key')),
                'pterodactyl:captcha:hcaptcha:site_key' => $this->config->get('pterodactyl.captcha.hcaptcha.site_key', ''),
                'pterodactyl:captcha:hcaptcha:secret_key_set' => filled($this->config->get('pterodactyl.captcha.hcaptcha.secret_key')),
                'pterodactyl:captcha:recaptcha:site_key' => $this->config->get('pterodactyl.captcha.recaptcha.site_key', ''),
                'pterodactyl:captcha:recaptcha:secret_key_set' => filled($this->config->get('pterodactyl.captcha.recaptcha.secret_key')),
                'pterodactyl:captcha:cap:site_key' => $this->config->get('pterodactyl.captcha.cap.site_key', ''),
                'pterodactyl:captcha:cap:secret_key_set' => filled($this->config->get('pterodactyl.captcha.cap.secret_key')),
                'pterodactyl:captcha:cap:server_url' => $this->config->get('pterodactyl.captcha.cap.server_url', ''),
            ],
            'passkeys' => [
                'passkeys:enabled' => (bool) $this->config->get('passkeys.enabled', true),
                'passkeys:max_per_user' => max(0, (int) $this->config->get('passkeys.max_per_user', 10)),
                'passkeys:relying_party_id' => (string) $this->config->get('passkeys.relying_party_id', ''),
                'passkeys:allowed_origins' => implode(', ', (array) $this->config->get('passkeys.allowed_origins', [])),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'general' => $schema->object(),
            'advanced' => $schema->object(),
            'mcp' => $schema->object(),
            'mail' => $schema->object(),
            'captcha' => $schema->object(),
            'passkeys' => $schema->object(),
        ];
    }
}
