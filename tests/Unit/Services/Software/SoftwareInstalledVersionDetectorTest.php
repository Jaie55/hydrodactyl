<?php

namespace Pterodactyl\Tests\Unit\Services\Software;

use Illuminate\Support\Facades\Cache;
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
        Cache::flush();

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

    public function testParsesModernPaperVersionHistory(): void
    {
        $parsed = $this->detector->parseVersionHistory(json_encode([
            'oldVersion' => '26.3-145-6bc56ab (MC: 26.3)',
            'currentVersion' => '26.3-272-d749869 (MC: 26.3)',
        ]));

        $this->assertSame('26.3', $parsed['version']);
        $this->assertSame('272', $parsed['build']);
    }

    public function testReadsVersionFromCommonGithubFiles(): void
    {
        $this->assertSame('6.3.11.7', $this->detector->parseGithubVersionFile(
            'Changelog.html',
            '<meta content="0; url=https://github.com/JustArchiNET/ArchiSteamFarm/releases/tag/6.3.11.7" http-equiv="refresh">'
        ));
        $this->assertSame('7.0.1.10', $this->detector->parseGithubVersionFile(
            'Directory.Build.props',
            '<Project><PropertyGroup><Version>7.0.1.10</Version></PropertyGroup></Project>'
        ));
        $this->assertSame('1.2.3', $this->detector->parseGithubVersionFile(
            'package.json',
            '{"name":"demo","version":"1.2.3"}'
        ));
        $this->assertSame('2.0.0', $this->detector->parseGithubVersionFile('VERSION', "2.0.0\n"));
        $this->assertSame('6.2.1', $this->detector->parseGithubVersionFile(
            'ServerPlugins/TShockAPI.deps.json',
            json_encode([
                'targets' => [
                    '.NETCoreApp,Version=v9.0' => [
                        'TShockAPI/6.2.1' => ['runtime' => ['TShockAPI.dll' => []]],
                    ],
                ],
            ])
        ));
        $this->assertNull($this->detector->parseGithubVersionFile('log.txt', 'random log'));
    }

    public function testReadsGithubJsonAndTeamspeakVersionMarkers(): void
    {
        $node = new \Pterodactyl\Models\Node();
        $node->daemonType = 'wings';
        $server = new \Pterodactyl\Models\Server();
        $server->setRelation('node', $node);

        $repository = Mockery::mock(WingsFileRepository::class);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getContent')->andReturnUsing(function (string $path) {
            if ($path === 'data/base/info.json') {
                return json_encode(['version' => '2.1.20']);
            }
            if ($path === 'CHANGELOG') {
                return "TeamSpeak 3 - Server Changelog\n\n## Server Release 3.13.9 9 November 2026\n";
            }

            throw new \RuntimeException('missing ' . $path);
        });

        $detector = new SoftwareInstalledVersionDetector(
            $repository,
            Mockery::mock(ElytraFileRepository::class),
            Mockery::mock(CalagopusFileRepository::class),
        );

        $this->assertSame('2.1.20', $detector->readJsonValue($server, 'data/base/info.json', 'version'));
        $this->assertSame('3.13.9', $detector->detectTeamspeakVersion($server));
    }

    public function testCachesGithubVersionDetectionPerServerUntilFresh(): void
    {
        $node = new \Pterodactyl\Models\Node();
        $node->daemonType = 'wings';
        $server = new \Pterodactyl\Models\Server();
        $server->id = 123;
        $server->setRelation('node', $node);

        $repository = Mockery::mock(WingsFileRepository::class);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getContent')->times(3)->andReturn(
            '<meta content="0; url=https://github.com/JustArchiNET/ArchiSteamFarm/releases/tag/6.3.11.7">'
        );

        $detector = new SoftwareInstalledVersionDetector(
            $repository,
            Mockery::mock(ElytraFileRepository::class),
            Mockery::mock(CalagopusFileRepository::class),
        );

        $this->assertSame('6.3.11.7', $detector->detectGithubVersion($server));
        $this->assertSame('6.3.11.7', $detector->detectGithubVersion($server));
        $this->assertSame('6.3.11.7', $detector->detectGithubVersion($server, true));

        SoftwareInstalledVersionDetector::forgetGithubVersion(123);
        $this->assertSame('6.3.11.7', $detector->detectGithubVersion($server));
    }

    public function testReadsVersionHistoryFromPaperDotFolder(): void
    {
        $node = new \Pterodactyl\Models\Node();
        $node->daemonType = 'wings';
        $server = new \Pterodactyl\Models\Server();
        $server->setRelation('node', $node);

        $repository = Mockery::mock(WingsFileRepository::class);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getContent')->andReturnUsing(function (string $path) {
            if ($path === '.paper/version_history.json') {
                return json_encode(['currentVersion' => '26.3-272-d749869 (MC: 26.3)']);
            }

            throw new \RuntimeException('missing ' . $path);
        });

        $detector = new SoftwareInstalledVersionDetector(
            $repository,
            Mockery::mock(ElytraFileRepository::class),
            Mockery::mock(CalagopusFileRepository::class),
        );

        $markers = $detector->readMinecraftMarkers($server);

        $this->assertSame('26.3', $markers['version']);
        $this->assertSame('272', $markers['build']);
    }

    public function testDetectsMinecraftVersionFromFabricVersionsDirectory(): void
    {
        Cache::flush();
        $node = new \Pterodactyl\Models\Node();
        $node->daemonType = 'wings';
        $server = new \Pterodactyl\Models\Server();
        $server->id = 321;
        $server->setRelation('node', $node);

        $repository = Mockery::mock(WingsFileRepository::class);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getContent')->andThrow(new \RuntimeException('missing'));
        $repository->shouldReceive('getDirectory')->with('versions')->once()->andReturn([
            ['name' => '26.2', 'directory' => true, 'file' => false],
        ]);
        $repository->shouldNotReceive('downloadFile');

        $detector = new SoftwareInstalledVersionDetector(
            $repository,
            Mockery::mock(ElytraFileRepository::class),
            Mockery::mock(CalagopusFileRepository::class),
        );

        $installed = $detector->detectMinecraft($server, [
            'provider' => 'fabric',
            'variables' => ['version' => 'MC_VERSION', 'build' => 'LOADER_VERSION'],
        ], ['MC_VERSION' => '26.1', 'LOADER_VERSION' => '0.16.10']);

        $this->assertSame('26.2', $installed['version']);
        $this->assertSame('0.16.10', $installed['build']);
    }

    public function testDetectsMinecraftVersionFromInstalledJarAndCachesIt(): void
    {
        Cache::flush();
        $node = new \Pterodactyl\Models\Node();
        $node->daemonType = 'wings';
        $server = new \Pterodactyl\Models\Server();
        $server->id = 322;
        $server->setRelation('node', $node);

        $repository = Mockery::mock(WingsFileRepository::class);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getContent')->andThrow(new \RuntimeException('missing'));
        $repository->shouldReceive('getDirectory')->with('versions')->twice()->andThrow(new \RuntimeException('missing'));
        $repository->shouldReceive('getDirectory')->with('/')->twice()->andReturn([
            ['name' => 'server.jar', 'file' => true, 'directory' => false, 'size' => 1234, 'modified' => '2026-12-31T19:27:18+01:00'],
        ]);
        $repository->shouldReceive('downloadFile')
            ->once()
            ->with('server.jar', Mockery::type('string'), 134217728)
            ->andReturnUsing(function (string $path, string $destination) {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
                $zip->addFromString('version.json', json_encode(['id' => '26.4.1']));
                $zip->close();
            });

        $detector = new SoftwareInstalledVersionDetector(
            $repository,
            Mockery::mock(ElytraFileRepository::class),
            Mockery::mock(CalagopusFileRepository::class),
        );

        $source = [
            'provider' => 'vanilla',
            'variables' => ['version' => 'VANILLA_VERSION', 'build' => null],
        ];
        $variables = ['VANILLA_VERSION' => '26.3', 'SERVER_JARFILE' => 'server.jar'];

        $installed = $detector->detectMinecraft($server, $source, $variables);
        $this->assertSame('26.4.1', $installed['version']);

        $cached = $detector->detectMinecraft($server, $source, $variables);
        $this->assertSame('26.4.1', $cached['version']);
    }

    public function testDetectsPaperBuildFromJarMetadata(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'hydro-paper-jar-');
        $this->assertNotFalse($path);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('version.json', json_encode(['id' => '26.4.1']));
        $zip->addFromString(
            'META-INF/libraries/io/papermc/paper/paper-api/26.4.1.build.94-beta/paper-api-26.4.1.build.94-beta.jar',
            '',
        );
        $zip->close();

        try {
            $metadata = $this->detector->parseMinecraftJarMetadata($path);
            $this->assertSame('26.4.1', $metadata['version']);
            $this->assertSame('94', $metadata['build']);
        } finally {
            @unlink($path);
        }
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
