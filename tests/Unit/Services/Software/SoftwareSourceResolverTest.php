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

        $vanilla = $this->makeEgg('Vanilla Minecraft', 'curl https://launchermeta.mojang.com/mc/game/version_manifest.json', [
            'VANILLA_VERSION' => 'latest',
        ]);
        $this->assertSame('vanilla', $this->resolver->resolve($vanilla)['provider']);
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
