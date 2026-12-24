<?php

namespace Pterodactyl\Services\Software;

use Pterodactyl\Services\Software\Contracts\SoftwareUpdateProvider;
use Pterodactyl\Services\Software\Providers\FabricProvider;
use Pterodactyl\Services\Software\Providers\ForgeProvider;
use Pterodactyl\Services\Software\Providers\GenericProvider;
use Pterodactyl\Services\Software\Providers\GithubProvider;
use Pterodactyl\Services\Software\Providers\MojangProvider;
use Pterodactyl\Services\Software\Providers\NeoForgeProvider;
use Pterodactyl\Services\Software\Providers\PaperMcProvider;
use Pterodactyl\Services\Software\Providers\PurpurProvider;
use Pterodactyl\Services\Software\Providers\SteamProvider;

class SoftwareProviderRegistry
{
    public function __construct(
        private PaperMcProvider $paperMc,
        private PurpurProvider $purpur,
        private MojangProvider $mojang,
        private FabricProvider $fabric,
        private ForgeProvider $forge,
        private NeoForgeProvider $neoForge,
        private GithubProvider $github,
        private SteamProvider $steam,
        private GenericProvider $generic,
    ) {
    }

    public function for(string $provider): SoftwareUpdateProvider
    {
        return match ($provider) {
            'papermc' => $this->paperMc,
            'purpur' => $this->purpur,
            'vanilla' => $this->mojang,
            'fabric', 'quilt' => $this->fabric,
            'forge' => $this->forge,
            'neoforge' => $this->neoForge,
            'github' => $this->github,
            'steam' => $this->steam,
            default => $this->generic,
        };
    }
}
