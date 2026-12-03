<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\RunScheduleTool;
use Pterodactyl\Mcp\Tools\ListSchedulesTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\CreateScheduleTool;
use Pterodactyl\Mcp\Tools\DeleteScheduleTool;
use Pterodactyl\Mcp\Tools\UpdateScheduleTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Services\Schedules\ProcessScheduleService;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class ScheduleToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function scheduleFor(int $serverId): Schedule
    {
        /** @var Schedule $schedule */
        $schedule = Schedule::factory()->create(['server_id' => $serverId]);

        return $schedule;
    }

    public function testSchedulesCanBeListed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(ListSchedulesTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server, $schedule) {
            $json->where('uuid', $server->uuid)
                ->has('schedules', 1, fn (AssertableJson $json) => $json
                    ->where('id', $schedule->id)
                    ->etc())
                ->etc();
        });
    }

    public function testScheduleCanBeCreated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $response = HydrodactylServer::actingAs($user)->tool(CreateScheduleTool::class, [
            'server' => $server->uuid,
            'name' => 'Nightly restart',
            'minute' => '0',
            'hour' => '4',
            'day_of_month' => '*',
            'month' => '*',
            'day_of_week' => '*',
            'is_active' => true,
            'only_when_online' => false,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('schedule.name', 'Nightly restart')
                ->where('schedule.cron.minute', '0')
                ->where('schedule.cron.hour', '4')
                ->etc();
        });

        $this->assertDatabaseHas('schedules', [
            'server_id' => $server->id,
            'name' => 'Nightly restart',
            'cron_minute' => '0',
            'cron_hour' => '4',
        ]);
    }

    public function testScheduleCanBeUpdated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(UpdateScheduleTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'name' => 'Updated',
            'minute' => '30',
            'hour' => '2',
            'day_of_month' => '*',
            'month' => '*',
            'day_of_week' => '*',
            'is_active' => false,
            'only_when_online' => true,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($schedule) {
            $json->where('schedule.id', $schedule->id)
                ->where('schedule.name', 'Updated')
                ->where('schedule.is_active', false)
                ->etc();
        });

        $this->assertFalse($schedule->refresh()->is_active);
    }

    public function testScheduleCanBeDeleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(DeleteScheduleTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($schedule) {
            $json->where('schedule_id', $schedule->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
    }

    public function testScheduleCanBeRun(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        $service = \Mockery::mock(ProcessScheduleService::class);
        $this->app->instance(ProcessScheduleService::class, $service);
        $service->shouldReceive('handle')
            ->once()
            ->with(\Mockery::on(fn ($value) => $value->is($schedule)), true);

        $response = HydrodactylServer::actingAs($user)->tool(RunScheduleTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($schedule) {
            $json->where('schedule_id', $schedule->id)
                ->where('status', 'accepted')
                ->etc();
        });
    }

    public function testSubuserWithoutSchedulePermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = HydrodactylServer::actingAs($user)->tool(ListSchedulesTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['schedule.read']);
    }
}
