<?php

namespace Pterodactyl\Tests\Unit\Services\Software;

use Mockery;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Repositories\Wings\DaemonFileRepository as WingsFileRepository;
use Pterodactyl\Repositories\Elytra\DaemonFileRepository as ElytraFileRepository;
use Pterodactyl\Repositories\Calagopus\DaemonFileRepository as CalagopusFileRepository;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;

class SoftwareInstalledVersionDetectorTest extends TestCase
{
    private SoftwareInstalledVersionDetector $detector;

    public function setUp(): void
    {
        parent::setUp();

        $this->detector = new SoftwareInstalledVersionDetector(
            Mockery::mock(WingsFileRepository::class),
            Mockery::mock(ElytraFileRepository::class),
            Mockery::mock(CalagopusFileRepository::class),
        );
    }

    public function testParsesPaperVersionHistory(): void
    {
        $parsed = $this->detector->parseVersionHistory(json_encode([
            'currentVersion' => 'git-Paper-196 (MC: 1.21.4)',
        ]));

        $this->assertSame('1.21.4', $parsed['version']);
        $this->assertSame('196', $parsed['build']);
    }

    public function testParsesServerLogsForPaperFabricAndForge(): void
    {
        $paper = $this->detector->parseServerLog(
            "[12:00:00 INFO]: Starting minecraft server version 1.21.4\n"
            . "[12:00:05 INFO]: This server is running Paper version git-Paper-232 (MC: 1.21.4)\n"
        );
        $this->assertSame('1.21.4', $paper['version']);
        $this->assertSame('232', $paper['build']);

        $fabric = $this->detector->parseServerLog(
            '[12:00:00 INFO]: Loading Minecraft 1.21.4 with Fabric Loader 0.16.10'
        );
        $this->assertSame('1.21.4', $fabric['version']);
        $this->assertSame('0.16.10', $fabric['build']);

        $forge = $this->detector->parseServerLog(
            '[12:00:00 INFO]: Forge mod loading, version 47.4.22, for MC 1.20.1'
        );
        $this->assertSame('1.20.1', $forge['version']);
        $this->assertSame('47.4.22', $forge['build']);
    }
}
