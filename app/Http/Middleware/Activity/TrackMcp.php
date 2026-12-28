<?php

namespace Pterodactyl\Http\Middleware\Activity;

use Illuminate\Http\Request;
use Pterodactyl\Facades\LogTarget;

class TrackMcp
{
    /**
     * Mark activity logged during this request as coming from the MCP server
     * so it can be distinguished from regular API key usage.
     */
    public function handle(Request $request, \Closure $next): mixed
    {
        LogTarget::setMcp(true);

        return $next($request);
    }
}
