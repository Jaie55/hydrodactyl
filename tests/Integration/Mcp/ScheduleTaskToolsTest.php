<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Permission;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\CreateScheduleTaskTool;
use Pterodactyl\Mcp\Tools\DeleteScheduleTaskTool;
use Pterodactyl\Mcp\Tools\UpdateScheduleTaskTool;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class ScheduleTaskToolsTest extends ClientApiIntegrationTestCase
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

    public function testTaskCanBeCreated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(CreateScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'action' => 'command',
            'payload' => 'say hello',
            'time_offset' => 60,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($schedule) {
            $json->where('schedule_id', $schedule->id)
                ->where('task.action', 'command')
                ->where('task.payload', 'say hello')
                ->etc();
        });

        $this->assertDatabaseHas('tasks', [
            'schedule_id' => $schedule->id,
            'action' => 'command',
            'payload' => 'say hello',
            'time_offset' => 60,
        ]);
    }

    public function testTaskActionPermissionIsRequired(): void
    {
        [$user, $server] = $this->generateTestAccount([
            Permission::ACTION_SCHEDULE_UPDATE,
            Permission::ACTION_CONTROL_STOP,
        ]);
        $schedule = $this->scheduleFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(CreateScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'action' => 'power',
            'payload' => 'start',
            'time_offset' => 0,
        ]);

        $response->assertHasErrors(['control.start']);
    }

    public function testTaskCanBeUpdated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        /** @var Task $task */
        $task = Task::factory()->create([
            'schedule_id' => $schedule->id,
            'sequence_id' => 1,
            'action' => 'command',
            'payload' => 'old',
            'time_offset' => 10,
        ]);

        $response = HydrodactylServer::actingAs($user)->tool(UpdateScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'task_id' => $task->id,
            'action' => 'power',
            'payload' => 'restart',
            'time_offset' => 30,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($task) {
            $json->where('task.id', $task->id)
                ->where('task.action', 'power')
                ->where('task.payload', 'restart')
                ->etc();
        });

        $this->assertSame('power', $task->refresh()->action);
        $this->assertSame('restart', $task->payload);
    }

    public function testTaskCanBeDeleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $schedule = $this->scheduleFor($server->id);

        /** @var Task $task */
        $task = Task::factory()->create([
            'schedule_id' => $schedule->id,
            'sequence_id' => 1,
        ]);

        $response = HydrodactylServer::actingAs($user)->tool(DeleteScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'task_id' => $task->id,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($task) {
            $json->where('task_id', $task->id)
                ->where('status', 'deleted')
                ->etc();
        });

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function testBackupTaskIsRejectedWhenBackupLimitIsZero(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);
        $server->update(['backup_limit' => 0]);
        $schedule = $this->scheduleFor($server->id);

        $response = HydrodactylServer::actingAs($user)->tool(CreateScheduleTaskTool::class, [
            'server' => $server->uuid,
            'schedule_id' => $schedule->id,
            'action' => 'backup',
            'time_offset' => 0,
        ]);

        $response->assertHasErrors(['backup limit']);
    }
}
