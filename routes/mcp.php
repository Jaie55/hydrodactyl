<?php

use Laravel\Mcp\Facades\Mcp;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Http\Middleware\LanguageMiddleware;
use Pterodactyl\Http\Middleware\Activity\TrackMcp;
use Pterodactyl\Http\Middleware\Activity\TrackAPIKey;
use Pterodactyl\Http\Middleware\Mcp\EnsureMcpEnabled;
use Pterodactyl\Http\Middleware\Api\AuthenticateIPAccess;
use Pterodactyl\Http\Middleware\Mcp\RequireAccountApiKey;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;

/*
|--------------------------------------------------------------------------
| MCP Server
|--------------------------------------------------------------------------
|
| Endpoint: /mcp
|
| MCP clients authenticate with an account API key. The endpoint is hidden
| unless it is explicitly enabled from the admin settings.
|
*/

Mcp::web('/mcp', HydrodactylServer::class)->middleware([
    EnsureMcpEnabled::class,
    'auth:sanctum',
    LanguageMiddleware::class,
    RequireAccountApiKey::class,
    TrackAPIKey::class,
    TrackMcp::class,
    RequireTwoFactorAuthentication::class,
    AuthenticateIPAccess::class,
    'throttle:api.client',
]);
