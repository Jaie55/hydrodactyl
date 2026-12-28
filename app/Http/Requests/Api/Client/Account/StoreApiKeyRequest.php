<?php

namespace Pterodactyl\Http\Requests\Api\Client\Account;

use IPTools\Range;
use Pterodactyl\Models\ApiKey;
use Illuminate\Validation\Validator;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class StoreApiKeyRequest extends ClientApiRequest
{
    public function rules(): array
    {
        $rules = ApiKey::getRules();

        return [
            'description' => $rules['memo'],
            'allowed_ips' => [...$rules['allowed_ips'], 'max:50'],
            'allowed_ips.*' => 'string',
            'mcp_scopes' => ['sometimes', 'array', 'distinct'],
            'mcp_scopes.*' => $rules['mcp_scopes.*'],
            'mcp_only' => $rules['mcp_only'],
        ];
    }

    /**
     * Check that each of the values entered is actually valid.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (in_array('admin', (array) $this->input('mcp_scopes', []), true) && !$this->user()?->root_admin) {
                $validator->errors()->add('mcp_scopes', __('exceptions.mcp.admin_scope_root_only'));
            }

            if (!is_array($ips = $this->input('allowed_ips'))) {
                return;
            }

            foreach ($ips as $index => $ip) {
                $valid = false;
                try {
                    $valid = Range::parse($ip)->valid();
                } catch (\Exception $exception) {
                    if ($exception->getMessage() !== 'Invalid IP address format') {
                        throw $exception;
                    }
                } finally {
                    $validator->errors()->addIf(!$valid, "allowed_ips.{$index}", __('exceptions.api.invalid_allowed_ip', ['ip' => $ip]));
                }
            }
        });
    }
}
