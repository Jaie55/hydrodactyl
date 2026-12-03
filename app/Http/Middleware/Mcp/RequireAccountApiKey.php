<?php

namespace Pterodactyl\Http\Middleware\Mcp;

use Illuminate\Http\Request;
use Pterodactyl\Models\ApiKey;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class RequireAccountApiKey
{
    /**
     * Only personal account API keys may use the MCP endpoint. Session
     * authenticated requests and application API keys are rejected.
     */
    public function handle(Request $request, \Closure $next): mixed
    {
        /** @var ApiKey|TransientToken|null $token */
        $token = $request->user()->currentAccessToken();

        if (!$token instanceof ApiKey || $token->key_type !== ApiKey::TYPE_ACCOUNT) {
            throw new AccessDeniedHttpException(__('exceptions.middleware.mcp_account_api_key_required'));
        }

        return $next($request);
    }
}
