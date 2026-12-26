<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\GetCustomNavigationTool;
use Pterodactyl\Mcp\Tools\UpdateCustomNavigationTool;

class AdminCustomNavigationToolsTest extends McpTestCase
{
    protected function tearDown(): void
    {
        Setting::query()->where('key', 'settings::app:custom_nav_items')->delete();
        Cache::forget('pterodactyl:settings:all');
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    public function testCustomNavigationCanBeUpdatedAndRead(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);

        $updated = $this->callMcpTool($admin, UpdateCustomNavigationTool::class, [
            'items' => [
                ['label' => 'Docs', 'url' => 'https://example.com/docs', 'icon' => 'book'],
                ['label' => '', 'url' => '', 'icon' => 'link'],
            ],
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->has('items', 1, fn (AssertableJson $json) => $json
                ->where('label', 'Docs')
                ->where('url', 'https://example.com/docs')
                ->where('icon', 'book')
                ->etc())
                ->etc();
        });

        $stored = Setting::query()->where('key', 'settings::app:custom_nav_items')->firstOrFail();
        $this->assertSame(
            [['label' => 'Docs', 'url' => 'https://example.com/docs', 'icon' => 'book']],
            json_decode((string) $stored->value, true),
        );

        $read = $this->callMcpTool($admin, GetCustomNavigationTool::class);

        $read->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->has('items', 1, fn (AssertableJson $json) => $json
                ->where('label', 'Docs')
                ->etc())
                ->etc();
        });
    }

    public function testMissingItemsArgumentDoesNotClearNavigation(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);

        $response = $this->callMcpTool($admin, UpdateCustomNavigationTool::class, [
            'idempotency_key' => 'do-not-clear',
        ]);

        $response->assertHasErrors(['items']);
        $this->assertDatabaseMissing('settings', ['key' => 'settings::app:custom_nav_items', 'value' => '[]']);
    }
}
