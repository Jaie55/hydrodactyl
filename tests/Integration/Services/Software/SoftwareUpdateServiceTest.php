<?php

namespace Pterodactyl\Tests\Integration\Services\Software;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Jobs\Server\ApplyEggChangeJob;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerOperation;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Software\SoftwareInstalledVersionDetector;
use Pterodactyl\Services\Software\SoftwareUpdateService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class SoftwareUpdateServiceTest extends ClientApiIntegrationTestCase
{
    private array $serverIds = [];
    private array $eggIds = [];
    private array $nestIds = [];

    protected function tearDown(): void
    {
        ServerOperation::query()->whereIn('server_id', $this->serverIds)->delete();
        ServerVariable::query()->whereIn('server_id', $this->serverIds)->delete();
        Server::query()->whereIn('id', $this->serverIds)->forceDelete();
        EggVariable::query()->whereIn('egg_id', $this->eggIds)->delete();
        Egg::query()->whereIn('id', $this->eggIds)->forceDelete();
        Nest::query()->whereIn('id', $this->nestIds)->forceDelete();

        parent::tearDown();
    }

    public function testStatusDetectsVanillaUpdateFromOfficialManifest(): void
    {
        Cache::flush();
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::response([
                'latest' => ['release' => '1.21.4', 'snapshot' => '26w01a'],
            ]),
        ]);

        [, $server] = $this->createMinecraftServer(
            'Vanilla Minecraft',
            'curl https://launchermeta.mojang.com/mc/game/version_manifest.json',
            ['VANILLA_VERSION' => '1.21.3'],
        );

        $status = app(SoftwareUpdateService::class)->status($server->fresh());

        $this->assertSame('vanilla', $status['provider']);
        $this->assertSame('1.21.3', $status['installed_version']);
        $this->assertSame('1.21.4', $status['latest_version']);
        $this->assertTrue($status['update_available']);
        $this->assertTrue($status['can_update']);
        $this->assertFalse($status['dismissed']);
        $this->assertSame('latest', $status['channel']['current'] ?? null);
    }

    public function testDismissHidesTheCurrentUpdateUntilNewerVersionAppears(): void
    {
        Cache::flush();
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::sequence()
                ->push(['latest' => ['release' => '1.21.4', 'snapshot' => '26w01a']])
                ->push(['latest' => ['release' => '1.21.4', 'snapshot' => '26w01a']])
                ->push(['latest' => ['release' => '1.21.5', 'snapshot' => '26w02a']]),
        ]);

        [, $server] = $this->createMinecraftServer(
            'Vanilla Minecraft',
            'curl https://launchermeta.mojang.com/mc/game/version_manifest.json',
            ['VANILLA_VERSION' => '1.21.3'],
        );

        $service = app(SoftwareUpdateService::class);
        $dismissed = $service->dismiss($server->fresh());
        $this->assertTrue($dismissed['dismissed']);

        // Dismissal persists while the same update is current.
        Cache::flush();
        $stillDismissed = $service->status($server->fresh());
        $this->assertTrue($stillDismissed['dismissed']);

        // A newer version invalidates the dismissal.
        Cache::flush();
        $newUpdate = $service->status($server->fresh());
        $this->assertSame('1.21.5', $newUpdate['latest_version']);
        $this->assertFalse($newUpdate['dismissed']);
    }

    public function testUpdateQueuesEggChangeWithNewVersionAndPreservesServerConfiguration(): void
    {
        Cache::flush();
        Queue::fake();
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::response([
                'latest' => ['release' => '1.21.4', 'snapshot' => '26w01a'],
            ]),
        ]);

        [$user, $server, $egg] = $this->createMinecraftServer(
            'Vanilla Minecraft',
            'curl https://launchermeta.mojang.com/mc/game/version_manifest.json',
            ['VANILLA_VERSION' => '1.21.3'],
        );
        $server->update([
            'startup' => 'java -custom -jar server.jar',
            'image' => 'ghcr.io/test/java21',
        ]);

        $result = app(SoftwareUpdateService::class)->update($server->fresh(), $user, false);

        $this->assertSame('pending', $result['status']);
        $this->assertDatabaseHas('server_operations', [
            'operation_id' => $result['operation_id'],
            'server_id' => $server->id,
            'type' => ServerOperation::TYPE_EGG_CHANGE,
        ]);

        Queue::assertPushed(ApplyEggChangeJob::class, function (ApplyEggChangeJob $job) use ($server, $egg, $user) {
            return $job->server->id === $server->id
                && $job->user->id === $user->id
                && $job->eggId === $egg->id
                && $job->nestId === $egg->nest_id
                && $job->dockerImage === 'ghcr.io/test/java21'
                && $job->startupCommand === 'java -custom -jar server.jar'
                && $job->environment['VANILLA_VERSION'] === 'latest'
                && $job->shouldWipe === false;
        });
    }

    public function testChannelChangeQueuesReinstallWithSelectedChannelAndBlocksWhenDisabled(): void
    {
        Queue::fake();

        [$user, $server, $egg] = $this->createMinecraftServer(
            'Vanilla Minecraft',
            'curl https://launchermeta.mojang.com/mc/game/version_manifest.json',
            ['VANILLA_VERSION' => '1.21.3'],
        );

        $service = app(SoftwareUpdateService::class);
        $result = $service->changeChannel($server->fresh(), $user, 'snapshot', false);

        $this->assertSame('pending', $result['status']);
        $this->assertDatabaseHas('server_operations', [
            'operation_id' => $result['operation_id'],
            'server_id' => $server->id,
            'type' => ServerOperation::TYPE_EGG_CHANGE,
        ]);

        Queue::assertPushed(ApplyEggChangeJob::class, function (ApplyEggChangeJob $job) use ($server, $egg) {
            return $job->server->id === $server->id
                && $job->eggId === $egg->id
                && $job->environment['VANILLA_VERSION'] === 'snapshot'
                && $job->shouldWipe === false;
        });

        $server->forceFill(['software_enabled' => false])->save();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $service->changeChannel($server->fresh(), $user, 'latest', false);
    }

    public function testPaperChannelChangeQueuesTargetVersionAndBuild(): void
    {
        Cache::flush();
        Queue::fake();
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

        $detector = \Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')->andReturn(['version' => '26.3', 'build' => '271']);
        $this->app->instance(SoftwareInstalledVersionDetector::class, $detector);

        [$user, $server, $egg] = $this->createMinecraftServer(
            'Paper',
            'curl https://fill.papermc.io/v3/projects/paper',
            ['MINECRAFT_VERSION' => 'latest', 'BUILD_NUMBER' => 'latest'],
        );

        $result = app(SoftwareUpdateService::class)->changeChannel($server->fresh(), $user, 'beta', false);

        $this->assertSame('pending', $result['status']);
        Queue::assertPushed(ApplyEggChangeJob::class, function (ApplyEggChangeJob $job) use ($server, $egg) {
            return $job->server->id === $server->id
                && $job->eggId === $egg->id
                && $job->environment['MINECRAFT_VERSION'] === '26.4.1'
                && $job->environment['BUILD_NUMBER'] === '94'
                && $job->shouldWipe === false;
        });
    }

    public function testImageBasedSoftwareUpdateQueuesTargetImageAndVersionVariable(): void
    {
        Cache::flush();
        Queue::fake();
        Http::fake([
            'https://api.github.com/repos/acme/image-app/releases/latest' => Http::response([
                'tag_name' => 'v1.3.0',
            ]),
        ]);

        [$user, $server] = $this->createMinecraftServer(
            'Image Based App',
            "#!/bin/sh\necho 'runs from image'\n",
            [
                'SOFTWARE_PROVIDER' => 'github',
                'SOFTWARE_REPO' => 'acme/image-app',
                'SOFTWARE_UPDATE_STRATEGY' => 'image',
                'SOFTWARE_VERSION' => '1.2.0',
            ],
            [
                'docker_images' => [
                    'Image App 1.2.0' => 'acme/image-app:1.2.0',
                    'Image App 1.3.0' => 'acme/image-app:1.3.0',
                ],
            ],
        );
        $server->update(['image' => 'acme/image-app:1.2.0']);

        $service = app(SoftwareUpdateService::class);
        $status = $service->status($server->fresh());
        $this->assertSame('1.2.0', $status['installed_version']);
        $this->assertSame('1.3.0', $status['latest_version']);
        $this->assertTrue($status['update_available']);
        $this->assertTrue($status['can_apply']);
        $this->assertSame('acme/image-app:1.3.0', $status['target_image']);

        $result = $service->update($server->fresh(), $user, false);
        $this->assertSame('pending', $result['status']);

        Queue::assertPushed(ApplyEggChangeJob::class, function (ApplyEggChangeJob $job) use ($server) {
            return $job->server->id === $server->id
                && $job->dockerImage === 'acme/image-app:1.3.0'
                && $job->environment['SOFTWARE_VERSION'] === '1.3.0'
                && $job->shouldWipe === false;
        });
    }

    public function testChannelChangeToEquivalentVersionUpdatesVariableWithoutReinstall(): void
    {
        Cache::flush();
        Queue::fake();
        Http::fake([
            'https://launchermeta.mojang.com/mc/game/version_manifest.json' => Http::response([
                'latest' => ['release' => '26.4.1', 'snapshot' => '26.4.1'],
            ]),
        ]);

        $detector = \Mockery::mock(SoftwareInstalledVersionDetector::class);
        $detector->shouldReceive('detectMinecraft')->andReturn(['version' => '26.4.1', 'build' => null]);
        $this->app->instance(SoftwareInstalledVersionDetector::class, $detector);

        [$user, $server, $egg] = $this->createMinecraftServer(
            'Vanilla Minecraft',
            'curl https://launchermeta.mojang.com/mc/game/version_manifest.json',
            ['VANILLA_VERSION' => 'latest'],
        );

        $result = app(SoftwareUpdateService::class)->changeChannel($server->fresh(), $user, 'snapshot', true);

        $this->assertFalse($result['reinstalled']);
        $this->assertNull($result['operation_id']);
        $this->assertSame('completed', $result['status']);
        Queue::assertNotPushed(ApplyEggChangeJob::class);

        $variableId = EggVariable::query()
            ->where('egg_id', $egg->id)
            ->where('env_variable', 'VANILLA_VERSION')
            ->value('id');
        $this->assertDatabaseHas('server_variables', [
            'server_id' => $server->id,
            'variable_id' => $variableId,
            'variable_value' => 'snapshot',
        ]);
    }

    public function testUnknownEggFallsBackToGenericReinstallableUpdate(): void
    {
        [, $server] = $this->createMinecraftServer(
            'VPS - Egg',
            "#!/bin/bash\necho hello",
            ['PORT' => '25565'],
        );

        $status = app(SoftwareUpdateService::class)->status($server->fresh());

        $this->assertSame('generic', $status['provider']);
        $this->assertNull($status['update_available']);
        $this->assertTrue($status['can_update']);
        $this->assertNotNull($status['message']);
    }

    /**
     * @return array{0: User, 1: Server, 2: Egg}
     */
    private function createMinecraftServer(string $eggName, string $script, array $variables, array $eggOverrides = []): array
    {
        $nest = Nest::factory()->create();
        $this->nestIds[] = $nest->id;

        $egg = Egg::factory()->for($nest)->create(array_merge([
            'name' => $eggName,
            'author' => 'admin@example.com',
            'startup' => 'java -jar server.jar',
            'docker_images' => ['Java 21' => 'ghcr.io/test/java21'],
            'config_stop' => 'stop',
            'config_startup' => '{}',
            'config_logs' => '{}',
            'config_files' => '{}',
            'script_install' => $script,
            'script_entry' => 'bash',
            'script_container' => 'alpine',
        ], $eggOverrides));
        $this->eggIds[] = $egg->id;

        $variablesByName = [];
        foreach ($variables as $env => $value) {
            $variable = EggVariable::factory()->create([
                'egg_id' => $egg->id,
                'name' => $env,
                'env_variable' => $env,
                'default_value' => 'latest',
                'user_viewable' => true,
                'user_editable' => true,
                'rules' => 'required|string',
            ]);
            $variablesByName[$env] = [$variable, $value];
        }

        $user = User::factory()->create();
        $server = $this->createServerModel([
            'user_id' => $user->id,
            'egg_id' => $egg->id,
            'nest_id' => $nest->id,
        ]);
        $this->serverIds[] = $server->id;

        foreach ($variablesByName as [$variable, $value]) {
            ServerVariable::query()->create([
                'server_id' => $server->id,
                'variable_id' => $variable->id,
                'variable_value' => $value,
            ]);
        }

        $server->update([
            'startup' => 'java -jar server.jar',
            'image' => 'ghcr.io/test/java21',
        ]);

        return [$user, $server->fresh(), $egg];
    }
}
