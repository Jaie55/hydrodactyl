<?php

namespace Pterodactyl\Tests\Unit\Services\Software;

use Pterodactyl\Services\Software\SoftwareChannelResolver;
use Pterodactyl\Tests\TestCase;

class SoftwareChannelResolverTest extends TestCase
{
    public function testResolvesFactorioAndMinecraftChannels(): void
    {
        $resolver = new SoftwareChannelResolver();

        $factorio = $resolver->resolve([
            'provider' => 'factorio',
            'variables' => ['version' => 'FACTORIO_VERSION'],
        ], ['FACTORIO_VERSION' => 'experimental']);

        $this->assertNotNull($factorio);
        $this->assertSame('FACTORIO_VERSION', $factorio['variable']);
        $this->assertSame('experimental', $factorio['current']);
        $this->assertSame(['latest', 'experimental'], array_column($factorio['options'], 'value'));

        $vanilla = $resolver->resolve([
            'provider' => 'vanilla',
            'variables' => ['version' => 'VANILLA_VERSION'],
        ], ['VANILLA_VERSION' => '1.21.4']);

        $this->assertNotNull($vanilla);
        $this->assertSame('latest', $vanilla['current']);
        $this->assertSame('1.21.4', $vanilla['current_value']);
        $this->assertSame('snapshot', $resolver->option($vanilla, 'snapshot')['value']);
        $this->assertNotNull($resolver->option(['options' => [['value' => '', 'label' => 'stable']]], ''));
        $this->assertNull($resolver->option($vanilla, 'not-a-channel'));

        $snapshot = $resolver->resolve([
            'provider' => 'vanilla',
            'variables' => ['version' => 'VANILLA_VERSION'],
        ], ['VANILLA_VERSION' => '26.4.1-rc-4']);
        $this->assertNotNull($snapshot);
        $this->assertSame('snapshot', $snapshot['current']);

        $unknown = $resolver->resolve([
            'provider' => 'vanilla',
            'variables' => ['version' => 'VANILLA_VERSION'],
        ], ['VANILLA_VERSION' => 'not-a-version']);
        $this->assertNotNull($unknown);
        $this->assertNull($unknown['current']);

        $this->assertNull($resolver->resolve([
            'provider' => 'papermc',
            'variables' => ['version' => 'MINECRAFT_VERSION'],
        ], ['MINECRAFT_VERSION' => 'latest']));
    }
}
