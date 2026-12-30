<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server;

use Mockery;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Permission;
use Pterodactyl\Services\Software\SoftwareUpdateService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class SoftwareUpdateControllerTest extends ClientApiIntegrationTestCase
{
    public function testStatusRequiresSoftwarePermission(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_WEBSOCKET_CONNECT]);

        $this->actingAs($user)
            ->getJson("/api/client/servers/{$server->uuid}/software/update")
            ->assertStatus(Response::HTTP_FORBIDDEN);
    }

    public function testStatusReturnsUpdateInformation(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_STARTUP_SOFTWARE]);

        $this->mock(SoftwareUpdateService::class, function ($mock) use ($server) {
            $mock->shouldReceive('status')
                ->once()
                ->with(Mockery::on(fn (Server $value) => $value->id === $server->id), false)
                ->andReturn([
                    'provider' => 'papermc',
                    'label' => 'Paper',
                    'installed_version' => '1.21.4',
                    'installed_build' => '100',
                    'latest_version' => '1.21.4',
                    'latest_build' => '232',
                    'update_available' => true,
                    'can_update' => true,
                    'message' => null,
                    'checked_at' => now()->toIso8601String(),
                ]);
        });

        $this->actingAs($user)
            ->getJson("/api/client/servers/{$server->uuid}/software/update")
            ->assertOk()
            ->assertJsonPath('provider', 'papermc')
            ->assertJsonPath('update_available', true)
            ->assertJsonPath('latest_build', '232');
    }

    public function testManualRefreshIsRateLimited(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_STARTUP_SOFTWARE]);
        $key = 'software-update-refresh:' . $server->id . ':' . $user->id;
        RateLimiter::clear($key);

        $this->mock(SoftwareUpdateService::class, function ($mock) {
            $mock->shouldReceive('status')->times(5)->andReturn(['provider' => 'papermc']);
        });

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)
                ->getJson("/api/client/servers/{$server->uuid}/software/update?refresh=1")
                ->assertOk();
        }

        $this->actingAs($user)
            ->getJson("/api/client/servers/{$server->uuid}/software/update?refresh=1")
            ->assertStatus(Response::HTTP_TOO_MANY_REQUESTS);

        RateLimiter::clear($key);
    }

    public function testUpdateQueuesSoftwareUpdate(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_STARTUP_SOFTWARE]);

        $this->mock(SoftwareUpdateService::class, function ($mock) use ($server, $user) {
            $mock->shouldReceive('update')
                ->once()
                ->with(
                    Mockery::on(fn (Server $value) => $value->id === $server->id),
                    Mockery::on(fn ($value) => $value->id === $user->id),
                    true,
                )
                ->andReturn([
                    'message' => 'queued',
                    'operation_id' => 'operation-123',
                    'status' => 'pending',
                ]);
        });

        $this->actingAs($user)
            ->postJson("/api/client/servers/{$server->uuid}/software/update", ['should_backup' => true])
            ->assertStatus(Response::HTTP_ACCEPTED)
            ->assertJsonPath('operation_id', 'operation-123');
    }

    public function testChannelChangeQueuesChannelSwitch(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_STARTUP_SOFTWARE]);

        $this->mock(SoftwareUpdateService::class, function ($mock) use ($server, $user) {
            $mock->shouldReceive('changeChannel')
                ->once()
                ->with(
                    Mockery::on(fn (Server $value) => $value->id === $server->id),
                    Mockery::on(fn ($value) => $value->id === $user->id),
                    'snapshot',
                    false,
                )
                ->andReturn([
                    'message' => 'queued',
                    'operation_id' => 'channel-123',
                    'status' => 'pending',
                ]);
        });

        $this->actingAs($user)
            ->postJson("/api/client/servers/{$server->uuid}/software/channel", ['channel' => 'snapshot'])
            ->assertStatus(Response::HTTP_ACCEPTED)
            ->assertJsonPath('operation_id', 'channel-123');
    }

    public function testChannelChangeAcceptsEmptyPublicBranchValue(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_STARTUP_SOFTWARE]);

        $this->mock(SoftwareUpdateService::class, function ($mock) use ($server, $user) {
            $mock->shouldReceive('changeChannel')
                ->once()
                ->with(
                    Mockery::on(fn (Server $value) => $value->id === $server->id),
                    Mockery::on(fn ($value) => $value->id === $user->id),
                    '',
                    false,
                )
                ->andReturn([
                    'message' => 'queued',
                    'operation_id' => 'channel-empty-123',
                    'status' => 'pending',
                ]);
        });

        $this->actingAs($user)
            ->postJson("/api/client/servers/{$server->uuid}/software/channel", ['channel' => ''])
            ->assertStatus(Response::HTTP_ACCEPTED)
            ->assertJsonPath('operation_id', 'channel-empty-123');
    }
}
