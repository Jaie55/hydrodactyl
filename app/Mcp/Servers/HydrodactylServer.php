<?php

namespace Pterodactyl\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Pterodactyl\Mcp\Tools\ReadFileTool;
use Pterodactyl\Mcp\Tools\GetServerTool;
use Pterodactyl\Mcp\Tools\ListFilesTool;
use Laravel\Mcp\Server\Attributes\Version;
use Pterodactyl\Mcp\Tools\ListServersTool;
use Pterodactyl\Mcp\Tools\GetServerLogsTool;
use Laravel\Mcp\Server\Attributes\Instructions;
use Pterodactyl\Mcp\Tools\GetServerStartupTool;
use Pterodactyl\Mcp\Tools\GetServerResourcesTool;

#[Name('Hydrodactyl')]
#[Version('1.0.0')]
#[Instructions('This server exposes Hydrodactyl game servers to MCP clients. Use list-servers to discover the UUID of a server, then pass that UUID to the other tools. Access is scoped to the permissions of the account API key used to connect.')]
class HydrodactylServer extends Server
{
    /**
     * @var array<int, class-string<\Laravel\Mcp\Server\Tool>>
     */
    protected array $tools = [
        ListServersTool::class,
        GetServerTool::class,
        GetServerResourcesTool::class,
        GetServerStartupTool::class,
        ListFilesTool::class,
        ReadFileTool::class,
        GetServerLogsTool::class,
    ];
}
