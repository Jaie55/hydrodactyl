<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Mcp\Tools\GetBrandingTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\UpdateBrandingTool;

class AdminBrandingToolsTest extends McpTestCase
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

        $response = $this->callMcpTool($admin, GetBrandingTool::class);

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

        $response = $this->callMcpTool($admin, UpdateBrandingTool::class, [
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

        $updated = $this->callMcpTool($admin, UpdateBrandingTool::class, [
            'logo_url' => 'https://example.com/logo.png',
        ]);

        $updated->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('branding.type', 'link')
                ->where('branding.value', 'https://example.com/logo.png')
                ->etc();
        });

        $removed = $this->callMcpTool($admin, UpdateBrandingTool::class, [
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

        $response = $this->callMcpTool($admin, UpdateBrandingTool::class, [
            'logo_base64' => $png,
            'logo_filename' => 'logo.png',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('branding.type', 'upload')
                ->etc();
        });

        $this->assertDatabaseHas('settings', ['key' => 'settings::app:logo:type', 'value' => 'upload']);
    }

    public function testNonHttpLogoUrlsAreRejected(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateBrandingTool::class, [
            'logo_url' => 'javascript:alert(1)',
        ]);

        $response->assertHasErrors(['logo URL']);
        $this->assertDatabaseMissing('settings', ['key' => 'settings::app:logo:type', 'value' => 'link']);
    }

    public function testOversizedBase64LogoIsRejectedBeforeDecoding(): void
    {
        $admin = $this->admin();

        $response = $this->callMcpTool($admin, UpdateBrandingTool::class, [
            'logo_base64' => str_repeat('A', 2_800_000),
        ]);

        $response->assertHasErrors(['logo']);
    }
}
