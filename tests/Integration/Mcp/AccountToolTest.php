<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\GetAccountTool;
use Illuminate\Testing\Fluent\AssertableJson;

class AccountToolTest extends McpTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testServerOwnerIsReportedAsOwner(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->createServerModel(['owner_id' => $user->id]);

        $response = $this->callMcpTool($user, GetAccountTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($user) {
            $json->where('user.id', $user->id)
                ->where('root_admin', false)
                ->where('role', 'server_owner')
                ->where('can_use_panel_admin_tools', false)
                ->where('servers.owned', 1)
                ->where('servers.subuser', 0)
                ->where('servers.accessible', 1)
                ->etc();
        });
    }

    public function testSubuserIsReportedAsSubuser(): void
    {
        [$user] = $this->generateTestAccount([Permission::ACTION_CONTROL_START]);

        $response = $this->callMcpTool($user, GetAccountTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('root_admin', false)
                ->where('role', 'server_subuser')
                ->where('can_use_panel_admin_tools', false)
                ->where('servers.owned', 0)
                ->where('servers.subuser', 1)
                ->where('servers.accessible', 1)
                ->etc();
        });
    }

    public function testPanelAdminRequiresTheAdminScopeForPanelTools(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['root_admin' => true]);
        /** @var ApiKey $key */
        $key = ApiKey::factory()->for($admin)->create([
            'key_type' => ApiKey::TYPE_ACCOUNT,
            'mcp_scopes' => ['admin'],
        ]);
        $admin->withAccessToken($key);

        $response = $this->callMcpTool($admin, GetAccountTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('root_admin', true)
                ->where('role', 'panel_admin')
                ->where('can_use_panel_admin_tools', true)
                ->where('mcp_scopes', ['admin'])
                ->where('effective_scopes', ['read', 'write', 'destructive', 'admin'])
                ->etc();
        });
    }

    public function testPanelAdminWithoutTheAdminScopeCannotUsePanelTools(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['root_admin' => true]);
        /** @var ApiKey $key */
        $key = ApiKey::factory()->for($admin)->create([
            'key_type' => ApiKey::TYPE_ACCOUNT,
            'mcp_scopes' => ['read', 'write'],
        ]);
        $admin->withAccessToken($key);

        $response = $this->callMcpTool($admin, GetAccountTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('root_admin', true)
                ->where('can_use_panel_admin_tools', false)
                ->where('mcp_scopes', ['read', 'write'])
                ->etc();
        });
    }

    public function testNonRootAccountNeverReportsAdminAsEffectiveScope(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['root_admin' => false]);
        /** @var ApiKey $key */
        $key = ApiKey::factory()->for($user)->create([
            'key_type' => ApiKey::TYPE_ACCOUNT,
            'mcp_scopes' => ['read', 'write', 'destructive', 'admin'],
        ]);
        $user->withAccessToken($key);

        $response = $this->callMcpTool($user, GetAccountTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('root_admin', false)
                ->where('effective_scopes', ['read', 'write', 'destructive'])
                ->where('can_use_panel_admin_tools', false)
                ->etc();
        });
    }
}
