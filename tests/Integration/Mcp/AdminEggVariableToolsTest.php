<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\EggVariable;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\CreateEggVariableTool;
use Pterodactyl\Mcp\Tools\DeleteEggVariableTool;
use Pterodactyl\Mcp\Tools\UpdateEggVariableTool;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class AdminEggVariableToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['root_admin' => true]);
    }

    private function egg(): Egg
    {
        $nest = Nest::factory()->create();

        return Egg::factory()->create([
            'nest_id' => $nest->id,
            'author' => 'author@example.com',
            'docker_images' => ['java' => 'ghcr.io/pterodactyl/yolks:java_21'],
            'config_stop' => 'stop',
            'config_startup' => '{}',
            'config_logs' => '{}',
            'config_files' => '{}',
        ]);
    }

    public function testEggVariableCanBeCreatedUpdatedAndDeleted(): void
    {
        $admin = $this->admin();
        $egg = $this->egg();

        $created = HydrodactylServer::actingAs($admin)->tool(CreateEggVariableTool::class, [
            'egg' => $egg->id,
            'name' => 'Server jar',
            'env_variable' => 'SERVER_JARFILE',
            'default_value' => 'server.jar',
            'rules' => 'required|string',
            'user_viewable' => true,
            'user_editable' => true,
        ]);

        $created->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('variable.env_variable', 'SERVER_JARFILE')
                ->where('variable.user_viewable', true)
                ->etc();
        });

        $this->assertDatabaseHas('egg_variables', [
            'egg_id' => $egg->id,
            'env_variable' => 'SERVER_JARFILE',
            'user_viewable' => true,
            'user_editable' => true,
        ]);

        $variable = EggVariable::query()
            ->where('egg_id', $egg->id)
            ->where('env_variable', 'SERVER_JARFILE')
            ->firstOrFail();
        $variableId = $variable->id;

        $updated = HydrodactylServer::actingAs($admin)->tool(UpdateEggVariableTool::class, [
            'egg' => $egg->id,
            'variable_id' => $variableId,
            'default_value' => 'other.jar',
            'user_editable' => false,
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($variableId) {
            $json->where('variable.id', $variableId)
                ->where('variable.default_value', 'other.jar')
                ->where('variable.user_editable', false)
                ->etc();
        });

        $deleted = HydrodactylServer::actingAs($admin)->tool(DeleteEggVariableTool::class, [
            'egg' => $egg->id,
            'variable_id' => $variableId,
        ]);

        $deleted->assertOk();
        $this->assertDatabaseMissing('egg_variables', ['id' => $variableId]);
    }
}
