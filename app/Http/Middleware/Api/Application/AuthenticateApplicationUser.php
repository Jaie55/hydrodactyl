<?php

namespace Pterodactyl\Http\Middleware\Api\Application;

use Illuminate\Http\Request;
use Pterodactyl\Models\ApiKey;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AuthenticateApplicationUser
{
    /**
     * Authenticate that the currently authenticated user is an administrator
     * and should be allowed to proceed through the application API.
     */
    public function handle(Request $request, \Closure $next): mixed
    {
        /** @var \Pterodactyl\Models\User|null $user */
        $user = $request->user();
        if (!$user || !$user->root_admin) {
            throw new AccessDeniedHttpException(__('exceptions.middleware.application_api_forbidden'));
        }

        /** @var \Laravel\Sanctum\PersonalAccessToken|\Pterodactyl\Models\ApiKey|\Laravel\Sanctum\TransientToken|null $token */
        $token = $user->currentAccessToken();
        if ($token instanceof ApiKey && $token->mcp_only) {
            throw new AccessDeniedHttpException(__('exceptions.middleware.mcp_only_key_restricted'));
        }

        return $next($request);
    }
}
