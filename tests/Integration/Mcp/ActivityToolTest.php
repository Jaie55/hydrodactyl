<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\GetServerActivityTool;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class ActivityToolTest extends ClientApiIntegrationTestCase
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

        $response = HydrodactylServer::actingAs($user)->tool(GetServerActivityTool::class, [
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

        $response = HydrodactylServer::actingAs($user)->tool(GetServerActivityTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['activity.read']);
    }
}
