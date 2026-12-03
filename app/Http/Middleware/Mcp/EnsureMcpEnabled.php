<?php

namespace Pterodactyl\Http\Middleware\Mcp;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class EnsureMcpEnabled
{
    /**
     * Hide the MCP endpoint while the feature is disabled.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (!config('pterodactyl.mcp.enabled', false)) {
            throw new NotFoundHttpException();
        }

        return $next($request);
    }
}
