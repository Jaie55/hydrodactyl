<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\LogTarget;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\RenameServerTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\GetServerActivityTool;

class ActivityToolTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testServerActivityCanBeRead(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $this->actingAs($user);
        Activity::event('server:test.event')->subject($server)->property('foo', 'bar')->log();

        $response = $this->callMcpTool($user, GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($server) {
            $json->where('uuid', $server->uuid)
                ->where('total', 1)
                ->has('entries', 1, fn (AssertableJson $json) => $json
                    ->where('event', 'server:test.event')
                    ->where('properties.foo', 'bar')
                    ->etc())
                ->etc();
        });
    }

    public function testSubuserWithoutActivityPermissionIsRejected(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['activity.read']);
    }

    public function testHiddenAdminActivityIsFiltered(): void
    {
        config()->set('activity.hide_admin_activity', true);

        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);
        $admin = User::factory()->create(['root_admin' => true]);

        $this->actingAs($admin);
        Activity::event('server:test.admin')->subject($server)->log();

        $response = $this->callMcpTool($owner, GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('total', 0)->has('entries', 0)->etc();
        });
    }

    public function testOtherActorPropertiesIpIsMasked(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);
        $other = User::factory()->create();

        $this->actingAs($other);
        Activity::event('server:test.ip')->subject($server)->property('ip', '203.0.113.7')->log();

        $response = $this->callMcpTool($owner, GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('entries.0.properties.ip', '[hidden]')->etc();
        });
    }

    public function testMcpServerActionsAreLinkedToTheServer(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        $this->callMcpTool($owner, RenameServerTool::class, [
            'server' => $server->uuid,
            'name' => 'Linked Activity',
        ])->assertOk();

        $response = $this->callMcpTool($owner, GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('total', 1)
                ->where('entries.0.event', 'server:settings.rename')
                ->etc();
        });
    }

    public function testActivityLogRecordsMcpRequests(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $owner->id]);

        LogTarget::setMcp(true);
        $this->actingAs($owner);
        Activity::event('server:test.mcp')->subject($server)->log();
        LogTarget::setMcp(false);

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'server:test.mcp',
            'is_mcp' => true,
        ]);

        $response = $this->callMcpTool($owner, GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('entries.0.event', 'server:test.mcp')
                ->where('entries.0.is_mcp', true)
                ->etc();
        });
    }
}
