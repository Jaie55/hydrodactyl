<?php

namespace Pterodactyl\Tests\Unit\Services\Software;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\Providers\AltvProvider;
use Pterodactyl\Services\Software\Providers\FactorioProvider;
use Pterodactyl\Services\Software\Providers\ForgeProvider;
use Pterodactyl\Services\Software\Providers\GenericProvider;
use Pterodactyl\Services\Software\Providers\GithubProvider;
use Pterodactyl\Services\Software\Providers\MojangProvider;
use Pterodactyl\Services\Software\Providers\PaperMcProvider;
use Pterodactyl\Services\Software\Providers\SteamProvider;
use Pterodactyl\Services\Software\Providers\TeamspeakProvider;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;
use Pterodactyl\Tests\TestCase;

class SoftwareProvidersTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function testPaperMcProviderReportsLatestStableMinecraftVersionAndBuild(): void
    {
        Http::fake([
            'https://fill.papermc.io/v3/projects/paper' => Http::response([
                'versions' => [
                    '26.4' => ['26.4.1', '26.4', '26.4-rc-2'],
                    '26.3' => ['26.3'],
                ],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4.1/builds?channel=STABLE' => Http::response([]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4.1/builds?channel=BETA' => Http::response([
                ['id' => 94, 'channel' => 'BETA'],
                ['id' => 93, 'channel' => 'BETA'],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4.1/builds?channel=ALPHA' => Http::response([
                ['id' => 87, 'channel' => 'ALPHA'],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4/builds?channel=STABLE' => Http::response([]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.3/builds?channel=STABLE' => Http::response([
                ['id' => 278, 'channel' => 'STABLE'],
                ['id' => 277, 'channel' => 'STABLE'],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.3/builds/271' => Http::response([
                'id' => 271,
                'channel' => 'STABLE',
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')
            ->once()
            ->andReturn(['version' => '26.3', 'build' => '271']);

        $source = [
            'provider' => 'papermc',
            'label' => 'Paper',
            'project' => 'paper',
            'variables' => ['version' => 'MINECRAFT_VERSION', 'build' => 'BUILD_NUMBER', 'build_type' => null],
        ];

        $result = (new PaperMcProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['MINECRAFT_VERSION' => 'latest', 'BUILD_NUMBER' => 'latest'],
            $detector,
        );

        $this->assertSame('26.3', $result['installed_version']);
        $this->assertSame('271', $result['installed_build']);
        $this->assertSame('26.3', $result['latest_version']);
        $this->assertSame('278', $result['latest_build']);
        $this->assertTrue($result['update_available']);
        $this->assertSame([
            'MINECRAFT_VERSION' => '26.3',
            'BUILD_NUMBER' => '278',
        ], $result['variables']);
        $this->assertSame('stable', $result['channel']['current'] ?? null);
        $this->assertSame(['stable', 'beta', 'alpha'], array_column($result['channel']['options'] ?? [], 'value'));
        $this->assertSame(
            ['MINECRAFT_VERSION' => '26.4.1', 'BUILD_NUMBER' => '94'],
            $result['channel']['options'][1]['variables'] ?? null,
        );
    }

    public function testPaperMcProviderTargetsSelectedBetaChannel(): void
    {
        Http::fake([
            'https://fill.papermc.io/v3/projects/paper' => Http::response([
                'versions' => [
                    '26.4' => ['26.4.1', '26.4'],
                    '26.3' => ['26.3'],
                ],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4.1/builds?channel=STABLE' => Http::response([]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4.1/builds?channel=BETA' => Http::response([
                ['id' => 94, 'channel' => 'BETA'],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4.1/builds?channel=ALPHA' => Http::response([
                ['id' => 87, 'channel' => 'ALPHA'],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.4/builds?channel=STABLE' => Http::response([]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.3/builds?channel=STABLE' => Http::response([
                ['id' => 278, 'channel' => 'STABLE'],
            ]),
            'https://fill.papermc.io/v3/projects/paper/versions/26.3/builds/271' => Http::response([
                'id' => 271,
                'channel' => 'STABLE',
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')
            ->once()
            ->andReturn(['version' => '26.3', 'build' => '271']);

        $result = (new PaperMcProvider())->check(
            new Egg(),
            new Server(),
            [
                'provider' => 'papermc',
                'label' => 'Paper',
                'project' => 'paper',
                'variables' => ['version' => 'MINECRAFT_VERSION', 'build' => 'BUILD_NUMBER', 'build_type' => null],
            ],
            ['MINECRAFT_VERSION' => '26.4.1', 'BUILD_NUMBER' => '94'],
            $detector,
        );

        $this->assertSame('beta', $result['channel']['current'] ?? null);
        $this->assertSame('26.4.1', $result['latest_version']);
        $this->assertSame('94', $result['latest_build']);
        $this->assertTrue($result['update_available']);
        $this->assertSame([
            'MINECRAFT_VERSION' => '26.4.1',
            'BUILD_NUMBER' => '94',
        ], $result['variables']);
    }

    public function testMojangProviderComparesVanillaVersions(): void
    {
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::response([
                'latest' => ['release' => '1.21.4', 'snapshot' => '26w01a'],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')
            ->once()
            ->andReturn(['version' => '1.21.3', 'build' => null]);

        $source = [
            'provider' => 'vanilla',
            'label' => 'Vanilla Minecraft',
            'variables' => ['version' => 'VANILLA_VERSION', 'build' => null, 'build_type' => null],
        ];

        $result = (new MojangProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['VANILLA_VERSION' => '1.21.3'],
            $detector,
        );

        $this->assertTrue($result['update_available']);
        $this->assertSame('1.21.4', $result['latest_version']);
        $this->assertSame(['VANILLA_VERSION' => 'latest'], $result['variables']);
    }

    public function testMojangProviderUsesSnapshotChannelWhenSelected(): void
    {
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::response([
                'latest' => ['release' => '1.21.4', 'snapshot' => '26w01a'],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')
            ->once()
            ->andReturn(['version' => '26w00a', 'build' => null]);

        $result = (new MojangProvider())->check(
            new Egg(),
            new Server(),
            [
                'provider' => 'vanilla',
                'label' => 'Vanilla Minecraft',
                'variables' => ['version' => 'VANILLA_VERSION', 'build' => null, 'build_type' => null],
            ],
            ['VANILLA_VERSION' => 'snapshot'],
            $detector,
        );

        $this->assertSame('26w01a', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame(['VANILLA_VERSION' => 'snapshot'], $result['variables']);
    }

    public function testMojangProviderInfersSnapshotChannelFromExactSnapshotVersion(): void
    {
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::response([
                'latest' => ['release' => '1.21.4', 'snapshot' => '26w02a'],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')
            ->once()
            ->andReturn(['version' => '26w01a', 'build' => null]);

        $result = (new MojangProvider())->check(
            new Egg(),
            new Server(),
            [
                'provider' => 'vanilla',
                'label' => 'Vanilla Minecraft',
                'variables' => ['version' => 'VANILLA_VERSION', 'build' => null, 'build_type' => null],
            ],
            ['VANILLA_VERSION' => '26w01a'],
            $detector,
        );

        $this->assertSame('26w02a', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame(['VANILLA_VERSION' => 'snapshot'], $result['variables']);
    }

    public function testForgeProviderResolvesPromotedBuildAndPreservesMcPrefix(): void
    {
        Http::fake([
            'https://files.minecraftforge.net/maven/net/minecraftforge/forge/promotions_slim.json' => Http::response([
                'promos' => [
                    '1.20.1-recommended' => '47.4.22',
                    '1.20.1-latest' => '47.4.22',
                ],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')
            ->once()
            ->andReturn(['version' => '1.20.1', 'build' => '1.20.1-47.4.20']);

        $source = [
            'provider' => 'forge',
            'label' => 'Forge Enhanced',
            'variables' => ['version' => 'MC_VERSION', 'build' => 'FORGE_VERSION', 'build_type' => 'BUILD_TYPE'],
        ];

        $result = (new ForgeProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['MC_VERSION' => '1.20.1', 'FORGE_VERSION' => '1.20.1-47.4.20', 'BUILD_TYPE' => 'recommended'],
            $detector,
        );

        $this->assertTrue($result['update_available']);
        $this->assertSame('47.4.22', $result['latest_build']);
        $this->assertSame('1.20.1-47.4.22', $result['variables']['FORGE_VERSION']);
        $this->assertSame('1.20.1', $result['variables']['MC_VERSION']);
    }

    public function testSteamProviderUsesAppManifestBuildAndUpToDateCheck(): void
    {
        Http::fake([
            'https://api.steamcmd.net/v1/info/258550' => Http::response(['data' => []]),
            'https://api.steampowered.com/ISteamApps/UpToDateCheck/v1/*' => Http::response([
                'response' => ['success' => true, 'up_to_date' => false],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectSteamBuild')
            ->once()
            ->andReturn('123456');

        $source = [
            'provider' => 'steam',
            'label' => 'Rust',
            'app_id' => 258550,
            'variables' => ['version' => null, 'build' => null, 'build_type' => null, 'app_id' => 'SRCDS_APPID'],
        ];

        $result = (new SteamProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['AUTO_UPDATE' => '0'],
            $detector,
        );

        $this->assertSame('123456', $result['installed_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame([], $result['variables']);
    }

    public function testSteamProviderReportsWhenSteamCannotCheckAnApp(): void
    {
        Http::fake([
            'https://api.steamcmd.net/v1/info/380870' => Http::response(['data' => []]),
            'https://api.steampowered.com/ISteamApps/UpToDateCheck/v1/*' => Http::response([
                'response' => ['success' => false, 'error' => "Couldn't get app info for the app specified."],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectSteamBuild')->once()->andReturn('10105838');

        $result = (new SteamProvider())->check(
            new Egg(),
            new Server(),
            [
                'provider' => 'steam',
                'label' => 'Project Zomboid',
                'app_id' => 380870,
                'variables' => ['version' => null, 'build' => null, 'build_type' => null, 'app_id' => 'SRCDS_APPID'],
            ],
            ['SRCDS_APPID' => '380870'],
            $detector,
        );

        $this->assertSame('10105838', $result['installed_version']);
        $this->assertNull($result['update_available']);
        $this->assertSame(__('ui.server.software.update.steam_check_unavailable'), $result['message']);
        $this->assertTrue($result['can_update']);
    }

    public function testSteamProviderKeepsInstalledBuildWhenFallbackRequestFails(): void
    {
        Http::fake([
            'https://api.steamcmd.net/v1/info/380870' => Http::response(['data' => []]),
            'https://api.steampowered.com/ISteamApps/UpToDateCheck/v1/*' => Http::response('', 500),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectSteamBuild')->once()->andReturn('10105838');

        $result = (new SteamProvider())->check(
            new Egg(),
            new Server(),
            [
                'provider' => 'steam',
                'label' => 'Project Zomboid',
                'app_id' => 380870,
                'variables' => ['version' => null, 'build' => null, 'build_type' => null, 'app_id' => 'SRCDS_APPID'],
            ],
            ['SRCDS_APPID' => '380870'],
            $detector,
        );

        $this->assertSame('10105838', $result['installed_version']);
        $this->assertNull($result['update_available']);
        $this->assertSame(__('ui.server.software.update.steam_check_unavailable'), $result['message']);
    }

    public function testSteamProviderUsesSteamCmdBranchesAndBuildsChannelOptions(): void
    {
        Http::fake([
            'https://api.steamcmd.net/v1/info/380870' => Http::response([
                'data' => [
                    '380870' => [
                        'depots' => [
                            'branches' => [
                                'pre-release' => [
                                    'buildid' => '27293642',
                                    'description' => 'Pre-release testing',
                                ],
                                'public' => [
                                    'buildid' => '27379959',
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectSteamBuild')->twice()->andReturn('10105838');

        $source = [
            'provider' => 'steam',
            'label' => 'Project Zomboid',
            'app_id' => 380870,
            'variables' => [
                'version' => null,
                'build' => null,
                'build_type' => null,
                'app_id' => 'SRCDS_APPID',
                'branch' => 'SRCDS_BETAID',
            ],
        ];

        $result = (new SteamProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['SRCDS_APPID' => '380870', 'SRCDS_BETAID' => ''],
            $detector,
        );

        $this->assertSame('10105838', $result['installed_version']);
        $this->assertSame('27379959', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame('SRCDS_BETAID', $result['channel']['variable']);
        $this->assertSame('', $result['channel']['current']);
        $this->assertSame(['', 'pre-release'], array_column($result['channel']['options'], 'value'));
        $this->assertSame('pre-release · Pre-release testing', $result['channel']['options'][1]['display']);

        $preRelease = (new SteamProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['SRCDS_APPID' => '380870', 'SRCDS_BETAID' => 'pre-release'],
            $detector,
        );
        $this->assertSame('27293642', $preRelease['latest_version']);
        $this->assertSame('pre-release', $preRelease['channel']['current']);
    }

    public function testGithubProviderResolvesImageUpdateFromCurrentTagAndAvailableTargetImage(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/image-app/releases/latest' => Http::response([
                'tag_name' => 'v1.3.0',
            ]),
        ]);

        $egg = new Egg();
        $egg->docker_images = [
            'Image App 1.2.0' => 'acme/image-app:1.2.0',
            'Image App 1.3.0' => 'acme/image-app:1.3.0',
            'Official 1.3.0' => 'registry.example.com/acme/image-app:1.3.0',
        ];
        $server = new Server();
        $server->image = 'acme/image-app:1.2.0';

        $source = [
            'provider' => 'github',
            'label' => 'Image App',
            'repo' => 'acme/image-app',
            'update_strategy' => 'image',
            'variables' => ['version' => 'SOFTWARE_VERSION', 'build' => null, 'build_type' => null],
        ];

        $result = (new GithubProvider())->check(
            $egg,
            $server,
            $source,
            ['SOFTWARE_VERSION' => '1.2.0'],
            Mockery::mock(SoftwareInstalledVersionDetector::class),
        );

        $this->assertSame('1.2.0', $result['installed_version']);
        $this->assertSame('1.3.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertTrue($result['can_apply']);
        $this->assertSame('acme/image-app:1.3.0', $result['target_image']);
        $this->assertSame(['SOFTWARE_VERSION' => '1.3.0'], $result['variables']);
        $this->assertNull($result['message']);
    }

    public function testGithubProviderBlocksImageUpdateWhenTargetImageIsMissing(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/image-app/releases/latest' => Http::response([
                'tag_name' => 'v1.3.0',
            ]),
        ]);

        $egg = new Egg();
        $egg->docker_images = [
            'Image App 1.2.0' => 'acme/image-app:1.2.0',
        ];
        $server = new Server();
        $server->image = 'acme/image-app:latest';

        $source = [
            'provider' => 'github',
            'label' => 'Image App',
            'repo' => 'acme/image-app',
            'update_strategy' => 'image',
            'variables' => ['version' => 'SOFTWARE_VERSION', 'build' => null, 'build_type' => null],
        ];

        $result = (new GithubProvider())->check(
            $egg,
            $server,
            $source,
            ['SOFTWARE_VERSION' => '1.2.0'],
            Mockery::mock(SoftwareInstalledVersionDetector::class),
        );

        $this->assertSame('1.2.0', $result['installed_version']);
        $this->assertSame('1.3.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertFalse($result['can_apply']);
        $this->assertNull($result['target_image']);
        $this->assertSame(
            __('ui.server.software.update.image_unavailable', ['version' => '1.3.0']),
            $result['message'],
        );
    }

    public function testGithubProviderIgnoresPrereleasesWhenFallingBackToTags(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/tool/releases/latest' => Http::response('', 404),
            'https://api.github.com/repos/acme/tool/releases?per_page=30' => Http::response([]),
            'https://api.github.com/repos/acme/tool/tags?per_page=30' => Http::response([
                ['name' => 'v2.0.0-rc.1'],
                ['name' => 'v2.0.0-beta.2'],
                ['name' => 'v2.0.0;rm -rf /'],
                ['name' => 'v1.9.0'],
            ]),
        ]);

        $source = [
            'provider' => 'github',
            'label' => 'Tool',
            'repo' => 'acme/tool',
            'variables' => ['version' => 'VERSION', 'build' => null, 'build_type' => null],
        ];

        $result = (new GithubProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['VERSION' => '1.8.0'],
            Mockery::mock(SoftwareInstalledVersionDetector::class),
        );

        $this->assertSame('1.8.0', $result['installed_version']);
        $this->assertSame('1.9.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
    }

    public function testGithubProviderSkipsMarkedPrereleaseLatestRelease(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/tool/releases/latest' => Http::response([
                'tag_name' => 'v3.0.0-rc.1',
                'prerelease' => true,
            ]),
            'https://api.github.com/repos/acme/tool/releases?per_page=30' => Http::response([
                ['tag_name' => 'v3.0.0-rc.1', 'prerelease' => true],
                ['tag_name' => 'v2.5.0', 'prerelease' => false],
            ]),
        ]);

        $source = [
            'provider' => 'github',
            'label' => 'Tool',
            'repo' => 'acme/tool',
            'variables' => ['version' => 'VERSION', 'build' => null, 'build_type' => null],
        ];

        $result = (new GithubProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['VERSION' => '2.0.0'],
            Mockery::mock(SoftwareInstalledVersionDetector::class),
        );

        $this->assertSame('2.5.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame(['VERSION' => 'v2.5.0'], $result['variables']);
    }

    public function testGithubProviderFallsBackToDetectedFileVersion(): void
    {
        Http::fake([
            'https://api.github.com/repos/JustArchiNET/ArchiSteamFarm/releases/latest' => Http::response([
                'tag_name' => '7.0.0.12',
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectGithubVersion')
            ->once()
            ->andReturn('6.3.11.7');

        $source = [
            'provider' => 'github',
            'label' => 'Generic C#',
            'repo' => 'JustArchiNET/ArchiSteamFarm',
            'variables' => ['version' => null, 'build' => null, 'build_type' => null],
        ];

        $result = (new GithubProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['GIT_ADDRESS' => 'https://github.com/JustArchiNET/ArchiSteamFarm'],
            $detector,
        );

        $this->assertSame('6.3.11.7', $result['installed_version']);
        $this->assertSame('7.0.0.12', $result['latest_version']);
        $this->assertTrue($result['update_available']);
    }

    public function testFactorioProviderComparesInstalledFileAgainstChannel(): void
    {
        Http::fake([
            'https://factorio.com/api/latest-releases' => Http::response([
                'stable' => ['headless' => '2.1.28'],
                'experimental' => ['headless' => '2.1.30'],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('readJsonValue')
            ->times(4)
            ->with(Mockery::type(Server::class), 'data/base/info.json', 'version')
            ->andReturn('2.1.20');

        $source = [
            'provider' => 'factorio',
            'label' => 'Factorio',
            'variables' => ['version' => 'FACTORIO_VERSION', 'build' => null, 'build_type' => null],
        ];

        $result = (new FactorioProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['FACTORIO_VERSION' => 'latest'],
            $detector,
        );

        $this->assertSame('2.1.20', $result['installed_version']);
        $this->assertSame('2.1.28', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame(['FACTORIO_VERSION' => 'latest'], $result['variables']);

        $experimental = (new FactorioProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['FACTORIO_VERSION' => 'experimental'],
            $detector,
        );
        $this->assertSame('2.1.30', $experimental['latest_version']);
        $this->assertSame(['FACTORIO_VERSION' => 'experimental'], $experimental['variables']);

        $pinnedStable = (new FactorioProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['FACTORIO_VERSION' => '2.1.28'],
            $detector,
        );
        $this->assertSame('latest', $pinnedStable['channel']['current'] ?? null);

        $pinnedExperimental = (new FactorioProvider())->check(
            new Egg(),
            new Server(),
            $source,
            ['FACTORIO_VERSION' => '2.1.29'],
            $detector,
        );
        $this->assertSame('experimental', $pinnedExperimental['channel']['current'] ?? null);
        $this->assertSame('2.1.30', $pinnedExperimental['latest_version']);
    }

    public function testAltvProviderComparesInstalledUpdateFile(): void
    {
        Http::fake([
            'https://cdn.alt-mp.com/server/release/x64_linux/update.json' => Http::response([
                'version' => '1.5.0',
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('readJsonValue')
            ->once()
            ->with(Mockery::type(Server::class), 'update.json', 'version')
            ->andReturn('1.4.0');

        $result = (new AltvProvider())->check(
            new Egg(),
            new Server(),
            ['provider' => 'altv', 'label' => 'alt:V', 'variables' => []],
            ['BUILD' => 'release'],
            $detector,
        );

        $this->assertSame('1.4.0', $result['installed_version']);
        $this->assertSame('1.5.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
    }

    public function testTeamspeakProviderComparesInstalledChangelogVersion(): void
    {
        Http::fake([
            'https://teamspeak.com/versions/server.json' => Http::response([
                'linux' => ['x86_64' => ['version' => '3.13.9']],
            ]),
        ]);

        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectTeamspeakVersion')
            ->once()
            ->andReturn('3.13.8');

        $result = (new TeamspeakProvider())->check(
            new Egg(),
            new Server(),
            [
                'provider' => 'teamspeak',
                'label' => 'Teamspeak3 Server',
                'variables' => ['version' => 'TS_VERSION', 'build' => null, 'build_type' => null],
            ],
            ['TS_VERSION' => 'latest'],
            $detector,
        );

        $this->assertSame('3.13.8', $result['installed_version']);
        $this->assertSame('3.13.9', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame(['TS_VERSION' => '3.13.9'], $result['variables']);
    }

    public function testOutboundRequestsAreGloballyRateLimitedPerHost(): void
    {
        Cache::flush();
        config()->set('hydrodactyl.software_update.outbound_limits', [
            'api.github.com' => ['max' => 2, 'decay' => 60],
            'default' => ['max' => 10, 'decay' => 60],
        ]);

        $provider = new class extends \Pterodactyl\Services\Software\Providers\AbstractSoftwareProvider {
            public function check(
                \Pterodactyl\Models\Egg $egg,
                \Pterodactyl\Models\Server $server,
                array $source,
                array $variables,
                SoftwareInstalledVersionDetector $detector,
            ): array {
                return $this->result($source, []);
            }

            public function guard(string $url): void
            {
                $this->guardOutboundRequest($url);
            }
        };

        $provider->guard('https://api.github.com/repos/a/b');
        $provider->guard('https://api.github.com/repos/b/c');

        $this->expectException(\RuntimeException::class);
        $provider->guard('https://api.github.com/repos/c/d');
    }

    public function testGenericProviderIsAlwaysUpdatableWithoutVersionComparison(): void
    {
        $detector = Mockery::mock(SoftwareInstalledVersionDetector::class);

        $result = (new GenericProvider())->check(
            new Egg(),
            new Server(),
            ['provider' => 'generic', 'label' => 'VPS - Egg', 'variables' => []],
            [],
            $detector,
        );

        $this->assertSame('generic', $result['provider']);
        $this->assertNull($result['update_available']);
        $this->assertTrue($result['can_update']);
    }
}
