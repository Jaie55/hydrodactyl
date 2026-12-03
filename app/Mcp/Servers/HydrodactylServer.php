<?php

namespace Pterodactyl\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Attributes\Instructions;

#[Name('Hydrodactyl')]
#[Version('1.0.0')]
#[Instructions('This server exposes Hydrodactyl resources to MCP clients. Access is scoped to the permissions of the account API key used to connect.')]
class HydrodactylServer extends Server
{
}
