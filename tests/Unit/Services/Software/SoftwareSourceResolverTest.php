<?php

namespace Pterodactyl\Tests\Unit\Services\Software;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Services\Software\SoftwareSourceResolver;

class SoftwareSourceResolverTest extends TestCase
{
    private SoftwareSourceResolver $resolver;

    public function setUp(): void
    {
        parent::setUp();

        $this->resolver = new SoftwareSourceResolver();
    }

    public function testResolvesPaperEggFromScript(): void
    {
        $egg = $this->makeEgg('Paper', 'curl -s https://fill.papermc.io/v3/projects/${PROJECT} && PROJECT=paper', [
            'MINECRAFT_VERSION' => 'latest',
            'BUILD_NUMBER' => 'latest',
        ]);

        $source = $this->resolver->resolve($egg);

        $this->assertSame('papermc', $source['provider']);
        $this->assertSame('paper', $source['project']);
        $this->assertSame('MINECRAFT_VERSION', $source['variables']['version']);
        $this->assertSame('BUILD_NUMBER', $source['variables']['build']);
    }

    public function testResolvesVelocityEggFromLegacyPaperMcScript(): void
    {
        $egg = $this->makeEgg('Velocity + Geyser', 'PROJECT=velocity && curl https://api.papermc.io/v2/projects/${PROJECT}', [
            'VELOCITY_VERSION' => 'latest',
            'BUILD_NUMBER' => 'latest',
        ]);

        $source = $this->resolver->resolve($egg);

        $this->assertSame('papermc', $source['provider']);
        $this->assertSame('velocity', $source['project']);
        $this->assertSame('VELOCITY_VERSION', $source['variables']['version']);
    }

    public function testResolvesLegacyPaperMcWebsiteApiEggs(): void
    {
        $travertine = $this->makeEgg('Travertine', "PROJECT=travertine\ncurl https://papermc.io/api/v2/projects/\${PROJECT}", [
            'MINECRAFT_VERSION' => 'latest',
            'BUILD_NUMBER' => 'latest',
        ]);
        $source = $this->resolver->resolve($travertine);
        $this->assertSame('papermc', $source['provider']);
        $this->assertSame('travertine', $source['project']);
        $this->assertSame('MINECRAFT_VERSION', $source['variables']['version']);

        $velocity = $this->makeEgg('Velocity', "PROJECT=velocity\ncurl https://papermc.io/api/v2/projects/\${PROJECT}", [
            'VELOCITY_VERSION' => 'latest',
            'BUILD_NUMBER' => 'latest',
        ]);
        $source = $this->resolver->resolve($velocity);
        $this->assertSame('papermc', $source['provider']);
        $this->assertSame('velocity', $source['project']);
        $this->assertSame('VELOCITY_VERSION', $source['variables']['version']);
    }

    public function testResolvesPurpurFabricForgeAndVanillaEggs(): void
    {
        $purpur = $this->makeEgg('Purpur', 'curl https://api.purpurmc.org/v2/purpur', [
            'MINECRAFT_VERSION' => 'latest',
            'BUILD_NUMBER' => 'latest',
        ]);
        $this->assertSame('purpur', $this->resolver->resolve($purpur)['provider']);

        $fabric = $this->makeEgg('Fabric', 'curl https://meta.fabricmc.net/v2/versions/game', [
            'MC_VERSION' => 'latest',
            'LOADER_VERSION' => 'latest',
            'FABRIC_VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($fabric);
        $this->assertSame('fabric', $source['provider']);
        $this->assertSame('MC_VERSION', $source['variables']['version']);
        $this->assertSame('LOADER_VERSION', $source['variables']['build']);

        $forge = $this->makeEgg('Forge Enhanced', 'curl https://files.minecraftforge.net/maven/net/minecraftforge/forge/promotions_slim.json', [
            'MC_VERSION' => 'latest',
            'BUILD_TYPE' => 'recommended',
            'FORGE_VERSION' => '',
        ]);
        $source = $this->resolver->resolve($forge);
        $this->assertSame('forge', $source['provider']);
        $this->assertSame('FORGE_VERSION', $source['variables']['build']);

        $neoforge = $this->makeEgg('Neoforge', 'curl https://maven.neoforged.net/api/maven/versions/releases/net/neoforged/neoforge', [
            'MC_VERSION' => 'latest',
            'BUILD_TYPE' => 'recommended',
            'NEOFORGE_VERSION' => '',
        ]);
        $source = $this->resolver->resolve($neoforge);
        $this->assertSame('neoforge', $source['provider']);
        $this->assertSame('BUILD_TYPE', $source['variables']['build_type']);

        $vanilla = $this->makeEgg('Vanilla Minecraft', 'curl https://launchermeta.mojang.com/mc/game/version_manifest.json', [
            'VANILLA_VERSION' => 'latest',
        ]);
        $this->assertSame('vanilla', $this->resolver->resolve($vanilla)['provider']);
    }

    public function testResolvesFactorioAltvAndTeamspeakEggs(): void
    {
        $factorio = $this->makeEgg('Factorio', 'curl https://factorio.com/api/latest-releases\ncurl https://github.com/tool/repo', [
            'FACTORIO_VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($factorio);
        $this->assertSame('factorio', $source['provider']);
        $this->assertSame('FACTORIO_VERSION', $source['variables']['version']);

        $altv = $this->makeEgg('alt:V', 'curl https://cdn.alt-mp.com/server/${BUILD}/x64_linux/update.json', [
            'BUILD' => 'release',
        ]);
        $this->assertSame('altv', $this->resolver->resolve($altv)['provider']);

        $teamspeak = $this->makeEgg('Teamspeak3 Server', 'curl https://teamspeak.com/versions/server.json', [
            'TS_VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($teamspeak);
        $this->assertSame('teamspeak', $source['provider']);
        $this->assertSame('TS_VERSION', $source['variables']['version']);
    }

    public function testResolvesSteamEggAndAppIdFromScriptOrVariable(): void
    {
        $egg = $this->makeEgg('Rust', './steamcmd.sh +app_update 258550', [
            'AUTO_UPDATE' => '0',
        ]);
        $source = $this->resolver->resolve($egg);
        $this->assertSame('steam', $source['provider']);
        $this->assertSame(258550, $source['app_id']);

        $eggWithVariable = $this->makeEgg('Project Zomboid', 'steamcmd +force_install_dir /mnt/server', [
            'SRCDS_APPID' => '380870',
        ]);
        $source = $this->resolver->resolve($eggWithVariable);
        $this->assertSame('steam', $source['provider']);
        $this->assertSame(380870, $source['app_id']);
    }

    public function testResolvesGithubRepoAndFallsBackToGeneric(): void
    {
        $github = $this->makeEgg('Lavalink', 'curl -L https://github.com/$GITHUB_PACKAGE/releases/download/$VERSION/app.jar', [
            'GITHUB_PACKAGE' => 'lavalink-devs/Lavalink',
            'VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($github);
        $this->assertSame('github', $source['provider']);
        $this->assertSame('lavalink-devs/Lavalink', $source['repo']);
        $this->assertSame('VERSION', $source['variables']['version']);

        $generic = $this->makeEgg('VPS - Egg', '#!/bin/bash echo hello', [
            'port2' => '',
        ]);
        $this->assertSame('generic', $this->resolver->resolve($generic)['provider']);

        $pythonGeneric = $this->makeEgg('python generic', "git clone \${GIT_ADDRESS} .", [
            'GIT_ADDRESS' => '',
        ]);
        $this->assertSame('generic', $this->resolver->resolve($pythonGeneric)['provider']);
    }

    public function testResolvesGithubReposFromApiUrlsAssignmentsAndVariables(): void
    {
        $api = $this->makeEgg('Impostor', 'curl --silent "https://api.github.com/repos/Impostor/Impostor/releases/latest"', [
            'VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($api);
        $this->assertSame('github', $source['provider']);
        $this->assertSame('Impostor/Impostor', $source['repo']);
        $this->assertSame('VERSION', $source['variables']['version']);

        $assignment = $this->makeEgg('Mindustry', "GITHUB_PACKAGE=Anuken/Mindustry\r\ncurl https://api.github.com/repos/\${GITHUB_PACKAGE}/releases/latest", [
            'VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($assignment);
        $this->assertSame('Anuken/Mindustry', $source['repo']);

        $sit = $this->makeEgg('Stay In Tarkov', 'curl https://api.github.com/repos/${SIT_PACKAGE}/releases/latest', [
            'SIT_PACKAGE' => 'stayintarkov/SIT.Aki-Server-Mod',
            'SIT_VERSION' => 'latest',
        ]);
        $source = $this->resolver->resolve($sit);
        $this->assertSame('stayintarkov/SIT.Aki-Server-Mod', $source['repo']);
        $this->assertSame('SIT_VERSION', $source['variables']['version']);
    }

    public function testGithubDetectionNormalizesReposAndIgnoresHelpersAndComments(): void
    {
        $clone = $this->makeEgg('Bastion', 'git clone -q --depth 1 https://github.com/TheBastionBot/Bastion.git ./', []);
        $source = $this->resolver->resolve($clone);
        $this->assertSame('github', $source['provider']);
        $this->assertSame('TheBastionBot/Bastion', $source['repo']);

        $helper = $this->makeEgg('Sinusbot', "wget https://www.sinusbot.com/dl/sinusbot.current.tar.bz2\nwget https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp", []);
        $this->assertSame('generic', $this->resolver->resolve($helper)['provider']);

        $fiveM = $this->makeEgg('FiveM', "git clone https://github.com/citizenfx/cfx-server-data.git /tmp\ncurl https://changelogs-live.fivem.net/api/changelog/versions/linux/server", [
            'FIVEM_VERSION' => 'recommended',
        ]);
        $this->assertSame('generic', $this->resolver->resolve($fiveM)['provider']);

        $lip = $this->makeEgg('LeviLamina', "wget https://api.github.com/repos/futrime/lip/releases/latest\nwine lip.exe install github.com/LiteLDev/LeviLamina", [
            'VERSION' => '',
        ]);
        $this->assertSame('LiteLDev/LeviLamina', $this->resolver->resolve($lip)['repo']);

        $comment = $this->makeEgg('Forgejo', "# See https://github.com/parkervcp/eggs\ncurl https://codeberg.org/forgejo/forgejo/releases/latest", [
            'VERSION' => 'latest',
        ]);
        $this->assertSame('generic', $this->resolver->resolve($comment)['provider']);

        $emptyGit = $this->makeEgg('Generic C#', "git clone \${GIT_ADDRESS} .\ncurl https://github.com/Someone/Tool/releases/latest", [
            'GIT_ADDRESS' => '',
        ]);
        $source = $this->resolver->resolve($emptyGit);
        $this->assertSame('github', $source['provider']);
        $this->assertSame('Someone/Tool', $source['repo']);
    }

    public function testResolvesExplicitSoftwareMetadataForImageBasedEggs(): void
    {
        $egg = $this->makeEgg(
            'Image Based App',
            "#!/bin/sh\necho 'runs from image'\n",
            [
                'SOFTWARE_PROVIDER' => 'github',
                'SOFTWARE_REPO' => 'acme/image-app',
                'SOFTWARE_UPDATE_STRATEGY' => 'image',
                'SOFTWARE_VERSION' => '1.2.0',
            ],
        );

        $source = $this->resolver->resolve($egg);

        $this->assertSame('github', $source['provider']);
        $this->assertSame('acme/image-app', $source['repo']);
        $this->assertSame('image', $source['update_strategy']);
        $this->assertSame('SOFTWARE_VERSION', $source['variables']['version']);
    }

    public function testDetectsVersionVariableUsedByScript(): void
    {
        $egg = $this->makeEgg('TShock', "curl https://api.github.com/repos/Pryaxis/TShock/releases/latest\nif [ -z \"\$TSHOCK_VERSION\" ]; then", [
            'TSHOCK_VERSION' => 'latest',
            'MAX_PLAYERS' => '8',
        ]);
        $source = $this->resolver->resolve($egg);
        $this->assertSame('github', $source['provider']);
        $this->assertSame('Pryaxis/TShock', $source['repo']);
        $this->assertSame('TSHOCK_VERSION', $source['variables']['version']);
    }

    private function makeEgg(string $name, string $script, array $variables): Egg
    {
        $egg = new Egg();
        $egg->name = $name;
        $egg->script_install = $script;
        $egg->features = [];
        $egg->docker_images = ['Java 21' => 'ghcr.io/test/java21'];
        $egg->setRelation('variables', collect($variables)->map(function ($default, $env) {
            $variable = new EggVariable();
            $variable->env_variable = $env;
            $variable->default_value = (string) $default;

            return $variable;
        })->values());

        return $egg;
    }
}
