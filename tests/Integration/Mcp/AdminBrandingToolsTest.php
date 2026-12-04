<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Mcp\Tools\GetBrandingTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\UpdateBrandingTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class AdminBrandingToolsTest extends ClientApiIntegrationTestCase
{
    private const KEYS = [
        'settings::app:brand_color',
        'settings::app:logo:type',
        'settings::app:logo:value',
        'settings::app:logo:history',
    ];

    protected function tearDown(): void
    {
        Setting::query()->whereIn('key', self::KEYS)->delete();
        Cache::forget('pterodactyl:settings:all');
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['root_admin' => true]);
    }

    public function testBrandingCanBeRead(): void
    {
        $admin = $this->admin();

        $response = HydrodactylServer::actingAs($admin)->tool(GetBrandingTool::class);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->has('branding.brand_color')
                ->has('branding.default_brand_color')
                ->has('branding.can_process_images')
                ->etc();
        });
    }

    public function testBrandColorCanBeUpdated(): void
    {
        $admin = $this->admin();

        $response = HydrodactylServer::actingAs($admin)->tool(UpdateBrandingTool::class, [
            'brand_color' => '#112233',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('branding.brand_color', '#112233')
                ->etc();
        });

        $this->assertDatabaseHas('settings', [
            'key' => 'settings::app:brand_color',
            'value' => '#112233',
        ]);
    }

    public function testLogoUrlCanBeUpdatedAndRemoved(): void
    {
        $admin = $this->admin();

        $updated = HydrodactylServer::actingAs($admin)->tool(UpdateBrandingTool::class, [
            'logo_url' => 'https://example.com/logo.png',
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('branding.type', 'link')
                ->where('branding.value', 'https://example.com/logo.png')
                ->etc();
        });

        $removed = HydrodactylServer::actingAs($admin)->tool(UpdateBrandingTool::class, [
            'remove_logo' => true,
        ]);

        $removed->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('branding.type', null)
                ->where('branding.value', null)
                ->etc();
        });
    }

    public function testLogoCanBeUploadedAsBase64(): void
    {
        $admin = $this->admin();

        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nXQAAAAASUVORK5CYII=';

        $response = HydrodactylServer::actingAs($admin)->tool(UpdateBrandingTool::class, [
            'logo_base64' => $png,
            'logo_filename' => 'logo.png',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('branding.type', 'upload')
                ->etc();
        });

        $this->assertDatabaseHas('settings', ['key' => 'settings::app:logo:type', 'value' => 'upload']);
    }
}
